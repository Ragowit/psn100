<?php

declare(strict_types=1);

namespace PSN100;

use Closure;
use InvalidArgumentException;
use PDO;
use RuntimeException;

/**
 * Orchestrates player progress updates for merged trophy titles.
 *
 * Resolves parent/child relationships, then delegates aggregate recalculation
 * to TrophyMergePlayerProgressRecalculator.
 */
final readonly class TrophyMergePlayerProgressUpdater
{
    /**
     * Players recalculated per statement; keeps each statement short and lets the admin page
     * receive progress between batches.
     */
    public const int ACCOUNT_BATCH_SIZE = 2000;

    private TrophyMergeRelationshipResolver $relationshipResolver;
    private TrophyMergePlayerProgressRecalculator $progressRecalculator;

    public function __construct(
        private PDO $database,
        ?TrophyMergeRelationshipResolver $relationshipResolver = null,
        ?TrophyMergePlayerProgressRecalculator $progressRecalculator = null,
        private int $accountBatchSize = self::ACCOUNT_BATCH_SIZE,
    ) {
        if ($accountBatchSize < 1) {
            throw new InvalidArgumentException('Account batch size must be at least 1.');
        }

        $this->relationshipResolver = $relationshipResolver ?? new TrophyMergeRelationshipResolver($database);
        $this->progressRecalculator = $progressRecalculator ?? new TrophyMergePlayerProgressRecalculator($database);
    }

    /**
     * Recalculates the merge parent's group progress for the players of one child title.
     *
     * Merging a child only changes the parent's trophy_earned rows for that child's players, so
     * only those players (in account batches) and the parent groups the child maps into are
     * recalculated. Use recomputeByParent() for a full recalculation.
     *
     * @param (Closure(int, int): void)|null $onBatchCompleted receives (completed batches, total batches)
     */
    public function updateTrophyGroupPlayer(int $childGameId, ?Closure $onBatchCompleted = null): void
    {
        $childNpCommunicationId = $this->getGameNpCommunicationId($childGameId);
        $parentNpCommunicationId = $this->getMergeParent($childNpCommunicationId);

        $this->forEachAccountBatch(
            $childNpCommunicationId,
            function (TrophyMergeAccountRange $range) use ($parentNpCommunicationId, $childNpCommunicationId): void {
                $this->progressRecalculator->recalculateGroupPlayer(
                    $parentNpCommunicationId,
                    [$childNpCommunicationId],
                    $range
                );
            },
            $onBatchCompleted
        );
    }

    /**
     * Recalculates the merge parent's title progress for the players of one child title.
     *
     * @param (Closure(int, int): void)|null $onBatchCompleted receives (completed batches, total batches)
     */
    public function updateTrophyTitlePlayer(int $childGameId, ?Closure $onBatchCompleted = null): void
    {
        $childNpCommunicationId = $this->getGameNpCommunicationId($childGameId);
        $parentNpCommunicationId = $this->getMergeParent($childNpCommunicationId);

        $this->forEachAccountBatch(
            $childNpCommunicationId,
            function (TrophyMergeAccountRange $range) use ($parentNpCommunicationId, $childNpCommunicationId): void {
                $this->progressRecalculator->recalculateTitlePlayer(
                    $parentNpCommunicationId,
                    [$childNpCommunicationId],
                    $range
                );
            },
            $onBatchCompleted
        );
    }

    public function recomputeByParent(string $parentNpCommunicationId): void
    {
        if (!MergeNpCommunicationId::matches($parentNpCommunicationId)) {
            throw new InvalidArgumentException('Parent must be a merge title.');
        }

        $childNpCommunicationIds = $this->relationshipResolver->getMergeChildrenByParent($parentNpCommunicationId);

        if ($childNpCommunicationIds === []) {
            throw new RuntimeException('Unable to locate child trophy titles.');
        }

        $this->progressRecalculator->recalculateGroupPlayer($parentNpCommunicationId, $childNpCommunicationIds);
        $this->progressRecalculator->recalculateTitlePlayer($parentNpCommunicationId, $childNpCommunicationIds);
    }

    /**
     * @return array{parent_np_communication_id:string, child_np_communication_ids:list<string>}
     */
    public function getMergeParentAndChildren(string $childNpCommunicationId): array
    {
        return $this->relationshipResolver->getMergeParentAndChildren($childNpCommunicationId);
    }

    private function getMergeParent(string $childNpCommunicationId): string
    {
        return $this->relationshipResolver->getMergeParentAndChildren($childNpCommunicationId)[
            'parent_np_communication_id'
        ];
    }

    /**
     * @param Closure(TrophyMergeAccountRange): void $work
     * @param (Closure(int, int): void)|null $onBatchCompleted
     */
    private function forEachAccountBatch(
        string $childNpCommunicationId,
        Closure $work,
        ?Closure $onBatchCompleted
    ): void {
        $ranges = TrophyMergeAccountRange::chunk(
            $this->getChildAccountIds($childNpCommunicationId),
            $this->accountBatchSize
        );
        $total = count($ranges);

        foreach ($ranges as $index => $range) {
            $work($range);

            if ($onBatchCompleted !== null) {
                $onBatchCompleted($index + 1, $total);
            }
        }
    }

    /**
     * @return list<int>
     */
    private function getChildAccountIds(string $childNpCommunicationId): array
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                account_id
            FROM
                trophy_title_player
            WHERE
                np_communication_id = :np_communication_id
            ORDER BY
                account_id
SQL
        );
        $query->bindValue(':np_communication_id', $childNpCommunicationId, PDO::PARAM_STR);
        $query->execute();

        /** @var list<int|string> $accountIds */
        $accountIds = $query->fetchAll(PDO::FETCH_COLUMN);

        return array_map(intval(...), $accountIds);
    }

    private function getGameNpCommunicationId(int $gameId): string
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT np_communication_id
            FROM   trophy_title
            WHERE  id = :id
SQL
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $npCommunicationId = $query->fetchColumn();

        if ($npCommunicationId === false) {
            throw new InvalidArgumentException('Game not found.');
        }

        return (string) $npCommunicationId;
    }
}
