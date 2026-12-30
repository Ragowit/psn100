<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOException;

/**
 * Merges a new title with the other versions of the same game, when they have the same trophies.
 */
final class AutomaticTrophyTitleMergeService
{
    private const int RETRY_DELAY_SECONDS = 5;

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /** @var array<string, list<array{group_id:string, order_id:int, name:string, detail:string}>> */
    private array $trophyCache = [];

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private readonly PDO $database,
        private readonly TrophyMergeService $trophyMergeService,
        private readonly TrophySetComparator $trophySetComparator = new TrophySetComparator(),
        private readonly \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    public function handleNewTitle(string $npCommunicationId): void
    {
        // A worker runs for days, and the trophies can have changed since the last new title.
        $this->trophyCache = [];
        $newTitle = $this->getTitleByNpCommunicationId($npCommunicationId);

        if ($newTitle === null) {
            return;
        }

        $matchingTitles = $this->findMatchingTitles($newTitle);

        if ($matchingTitles === []) {
            return;
        }

        $cloneCandidate = $this->selectCloneCandidate($matchingTitles);

        if ($cloneCandidate !== null) {
            $comparison = $this->compareTrophies(
                $cloneCandidate['np_communication_id'],
                $newTitle['np_communication_id']
            );

            if (!$comparison['matches']) {
                return;
            }

            $mergeMethod = $this->trophySetComparator->selectMergeMethod($comparison);

            if ($mergeMethod === null) {
                $this->logAmbiguousNameMerge(
                    $newTitle['np_communication_id'],
                    $cloneCandidate['np_communication_id']
                );

                return;
            }

            if ($this->shouldCopyPlatforms($cloneCandidate['platforms'], $newTitle['platforms'])) {
                $this->retryLockConflicts(fn () => $this->trophyMergeService->copyGameData(
                    $newTitle['np_communication_id'],
                    $cloneCandidate['np_communication_id']
                ));

                $this->clearTrophyCache(
                    $newTitle['np_communication_id'],
                    $cloneCandidate['np_communication_id']
                );
            }

            $this->mergeAndReportWarnings(
                $newTitle['id'],
                $cloneCandidate['id'],
                $mergeMethod,
                $newTitle['np_communication_id'],
                $cloneCandidate['np_communication_id']
            );

            return;
        }

        $gamesToMerge = $this->createUniqueGameList($newTitle, $matchingTitles);
        $gameToClone = $this->selectGameToClone($gamesToMerge);

        if ($gameToClone === null) {
            return;
        }

        $mergeMethods = [];
        foreach ($gamesToMerge as $game) {
            $comparison = $this->compareTrophies(
                $gameToClone['np_communication_id'],
                $game['np_communication_id']
            );

            if (!$comparison['matches']) {
                continue;
            }

            $mergeMethod = $this->trophySetComparator->selectMergeMethod($comparison);

            if ($mergeMethod === null) {
                $this->logAmbiguousNameMerge(
                    $game['np_communication_id'],
                    $gameToClone['np_communication_id']
                );

                continue;
            }

            $mergeMethods[$game['id']] = $mergeMethod;
        }

        if ($mergeMethods === []) {
            return;
        }

        $cloneInfo = $this->retryLockConflicts(
            fn (): array => $this->trophyMergeService->cloneGameWithInfo($gameToClone['id'])
        );
        $parentGameId = (int) $cloneInfo['clone_game_id'];

        foreach ($gamesToMerge as $game) {
            if (!isset($mergeMethods[$game['id']])) {
                continue;
            }

            $this->mergeAndReportWarnings(
                $game['id'],
                $parentGameId,
                $mergeMethods[$game['id']],
                $game['np_communication_id'],
                $gameToClone['np_communication_id']
            );
        }
    }

    /**
     * @return array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * }|null
     */
    private function getTitleByNpCommunicationId(string $npCommunicationId): ?array
    {
        $normalStatus = GameAvailabilityStatus::NORMAL->value;

        $query = $this->database->prepare(
            "SELECT tt.id, tt.np_communication_id, tt.name, tt.platform, COALESCE(ttm.status, {$normalStatus}) AS status
            FROM trophy_title tt
            LEFT JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.np_communication_id = :np_communication_id"
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $row = $query->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return null;
        }

        $platform = $row['platform'] ?? null;

        return [
            'id' => (int) $row['id'],
            'np_communication_id' => (string) $row['np_communication_id'],
            'name' => (string) $row['name'],
            'platform' => $platform,
            'platforms' => $this->parsePlatforms($platform),
            'status' => (int) ($row['status'] ?? GameAvailabilityStatus::NORMAL->value),
        ];
    }

    /**
     * @param array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * } $newTitle
     * @return list<array{
     *     id: int,
     *     np_communication_id: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     is_clone: bool,
     *     matches_by_order: bool,
     *     status: int,
     * }>
     */
    private function findMatchingTitles(array $newTitle): array
    {
        $normalStatus = GameAvailabilityStatus::NORMAL->value;
        $mergedStatus = GameAvailabilityStatus::MERGED->value;

        $query = $this->database->prepare(
            "SELECT tt.id, tt.np_communication_id, tt.platform, COALESCE(ttm.status, {$normalStatus}) AS status
            FROM trophy_title tt
            LEFT JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.name = :name
                AND tt.np_communication_id != :np_communication_id
                AND COALESCE(ttm.status, {$normalStatus}) != {$mergedStatus}"
        );
        $query->bindValue(':name', $newTitle['name'], PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $newTitle['np_communication_id'], PDO::PARAM_STR);
        $query->execute();

        $matches = [];

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $comparison = $this->compareTrophies(
                $newTitle['np_communication_id'],
                (string) $row['np_communication_id']
            );

            if (!$comparison['matches']) {
                continue;
            }

            $npCommunicationId = (string) $row['np_communication_id'];
            $platform = $row['platform'] ?? null;

            $matches[] = [
                'id' => (int) $row['id'],
                'np_communication_id' => $npCommunicationId,
                'platform' => $platform,
                'platforms' => $this->parsePlatforms($platform),
                'is_clone' => MergeNpCommunicationId::matches($npCommunicationId),
                'matches_by_order' => $comparison['orderMatches'],
                'status' => (int) ($row['status'] ?? GameAvailabilityStatus::NORMAL->value),
            ];
        }

        return $matches;
    }

    /**
     * @param list<array{
     *     id: int,
     *     np_communication_id: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     is_clone: bool,
     *     matches_by_order: bool,
     *     status: int,
     * }> $matches
     * @return array{
     *     id: int,
     *     np_communication_id: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     is_clone: bool,
     *     matches_by_order: bool,
     *     status: int,
     * }|null
     */
    private function selectCloneCandidate(array $matches): ?array
    {
        return array_find(
            $matches,
            static fn (array $candidate): bool => $candidate['is_clone'] && $candidate['matches_by_order']
        ) ?? array_find(
            $matches,
            static fn (array $candidate): bool => $candidate['is_clone']
        );
    }

    /**
     * @param array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * } $newTitle
     * @param list<array{
     *     id: int,
     *     np_communication_id: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     is_clone: bool,
     *     matches_by_order: bool,
     *     status: int,
     * }> $matches
     * @return list<array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * }>
     */
    private function createUniqueGameList(array $newTitle, array $matches): array
    {
        $games = [
            $newTitle['id'] => $newTitle,
        ];

        foreach ($matches as $match) {
            if (MergeNpCommunicationId::matches($match['np_communication_id'])) {
                continue;
            }

            if ($match['status'] === GameAvailabilityStatus::MERGED->value) {
                continue;
            }

            $games[$match['id']] = [
                'id' => $match['id'],
                'np_communication_id' => $match['np_communication_id'],
                'name' => $newTitle['name'],
                'platform' => $match['platform'],
                'platforms' => $match['platforms'],
                'status' => $match['status'],
            ];
        }

        return array_values($games);
    }

    /**
     * @param list<array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * }> $games
     * @return array{
     *     id: int,
     *     np_communication_id: string,
     *     name: string,
     *     platform: ?string,
     *     platforms: list<string>,
     *     status: int,
     * }|null
     */
    private function selectGameToClone(array $games): ?array
    {
        $isEligible = static fn (array $game): bool => !MergeNpCommunicationId::matches($game['np_communication_id'])
            && $game['status'] !== GameAvailabilityStatus::MERGED->value;

        return array_find(
            $games,
            fn (array $game): bool => $isEligible($game) && $this->hasPs5OrPsvr2($game['platforms'])
        ) ?? array_find($games, $isEligible);
    }

    /**
     * @return array{matches:bool, orderMatches:bool, nameMatches:bool}
     */
    private function compareTrophies(string $leftNpCommunicationId, string $rightNpCommunicationId): array
    {
        return $this->trophySetComparator->compare(
            $this->getTrophiesByNpCommunicationId($leftNpCommunicationId),
            $this->getTrophiesByNpCommunicationId($rightNpCommunicationId),
        );
    }

    private function logAmbiguousNameMerge(string $childNpCommunicationId, string $parentNpCommunicationId): void
    {
        error_log(
            sprintf(
                'Automatic trophy merge skipped due to ambiguous name mapping between %s and %s.',
                $childNpCommunicationId,
                $parentNpCommunicationId
            )
        );
    }

    private function mergeAndReportWarnings(
        int $childGameId,
        int $parentGameId,
        TrophyMergeMethod $mergeMethod,
        string $childNpCommunicationId,
        string $parentNpCommunicationId
    ): void {
        $message = $this->retryLockConflicts(
            fn (): string => $this->trophyMergeService->mergeGames($childGameId, $parentGameId, $mergeMethod)
        );

        if ($message !== 'The games have been merged.') {
            error_log(
                sprintf(
                    'Automatic trophy merge between %s and %s returned warnings: %s',
                    $childNpCommunicationId,
                    $parentNpCommunicationId,
                    $message
                )
            );
        }
    }

    /**
     * Every step is a transaction of its own. A title is only new once, so nobody would come back to a step that
     * another transaction was in the way of.
     *
     * @template T
     * @param \Closure(): T $step
     * @return T
     */
    private function retryLockConflicts(\Closure $step): mixed
    {
        while (true) {
            try {
                return $step();
            } catch (PDOException $exception) {
                if (!DatabaseLockConflict::matches($exception)) {
                    throw $exception;
                }

                ($this->sleeper)(self::RETRY_DELAY_SECONDS);
            }
        }
    }

    /**
     * @return list<array{group_id:string, order_id:int, name:string, detail:string}>
     */
    private function getTrophiesByNpCommunicationId(string $npCommunicationId): array
    {
        if (isset($this->trophyCache[$npCommunicationId])) {
            return $this->trophyCache[$npCommunicationId];
        }

        $query = $this->database->prepare(
            'SELECT group_id, order_id, name, detail
            FROM trophy
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $trophies = [];

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $trophies[] = [
                'group_id' => (string) $row['group_id'],
                'order_id' => (int) $row['order_id'],
                'name' => ((string) $row['name']) |> trim(...),
                'detail' => ((string) ($row['detail'] ?? '')) |> trim(...),
            ];
        }

        $this->trophyCache[$npCommunicationId] = $trophies;

        return $trophies;
    }

    private function clearTrophyCache(string ...$npCommunicationIds): void
    {
        foreach ($npCommunicationIds as $npCommunicationId) {
            unset($this->trophyCache[$npCommunicationId]);
        }
    }

    /**
     * @param list<string> $clonePlatforms
     * @param list<string> $newPlatforms
     */
    private function shouldCopyPlatforms(array $clonePlatforms, array $newPlatforms): bool
    {
        if (!$this->hasPs5OrPsvr2($newPlatforms)) {
            return false;
        }

        return !$this->hasPs5OrPsvr2($clonePlatforms);
    }

    /**
     * @param list<string> $platforms
     */
    private function hasPs5OrPsvr2(array $platforms): bool
    {
        return array_any($platforms, Platform::usesPlayStation5Assets(...));
    }

    /**
     * @return list<string>
     */
    private function parsePlatforms(?string $platforms): array
    {
        if ($platforms === null) {
            return [];
        }

        return CommaSeparatedValues::parseUppercaseTrimmed($platforms);
    }
}
