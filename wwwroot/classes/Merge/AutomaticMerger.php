<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\StoredTitle;
use PSN100\DatabaseLock;
use PSN100\GameAvailabilityStatus;
use PSN100\MergeNpCommunicationId;
use PSN100\Platform;
use PSN100\Psn100Logger;

/**
 * Merges a new title with the other versions of the same game, when they have the same name and the same trophies.
 */
final readonly class AutomaticMerger
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /** The versions of a new game are often found at the same time, and only one worker can clone the game. */
    private const string LOCK_NAME = 'psn100_automatic_merge';

    private GameMerger $merger;

    private GameCloner $cloner;

    private GameCopier $copier;

    private Psn100Logger $logger;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->merger = new GameMerger($database, $sleeper);
        $this->cloner = new GameCloner($database, $sleeper);
        $this->copier = new GameCopier($database, $sleeper);
        $this->logger = new Psn100Logger($database);
    }

    public function mergeNewTitle(string $npCommunicationId): void
    {
        DatabaseLock::run($this->database, self::LOCK_NAME, function () use ($npCommunicationId): void {
            $title = StoredTitle::load($this->database, $npCommunicationId);

            // The worker that found another version may have merged them both.
            if ($title->title === null || $title->isMerged()) {
                return;
            }

            $versions = $this->findOtherVersions($title);
            $mergedGame = $this->findMergedGame($title, $versions);

            if ($mergedGame !== null) {
                $this->mergeIntoExistingGame($title, $mergedGame);
            } elseif ($versions !== []) {
                $this->mergeIntoNewGame([$title, ...$versions]);
            }
        });
    }

    /**
     * @return list<StoredTitle> The titles with the same name and trophies that are not merged into another. Merged
     *     games are among them.
     */
    private function findOtherVersions(StoredTitle $title): array
    {
        $query = $this->database->prepare(
            'SELECT tt.np_communication_id
            FROM trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.name = :name
                AND tt.np_communication_id <> :np_communication_id
                AND ttm.status <> :merged
            ORDER BY tt.id'
        );
        $query->bindValue(':name', $title->title['name'] ?? '', PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $title->npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':merged', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        $query->execute();
        $versions = [];

        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $npCommunicationId) {
            $version = StoredTitle::load($this->database, $npCommunicationId);

            if (VersionSimilarity::compare($title, $version) !== VersionSimilarity::Different) {
                $versions[] = $version;
            }
        }

        return $versions;
    }

    /**
     * @param list<StoredTitle> $versions
     */
    private function findMergedGame(StoredTitle $title, array $versions): ?StoredTitle
    {
        $mergedGames = array_filter(
            $versions,
            static fn (StoredTitle $version): bool => MergeNpCommunicationId::matches($version->npCommunicationId)
        );

        return array_find(
            $mergedGames,
            static fn (StoredTitle $game): bool => VersionSimilarity::compare($title, $game)
                === VersionSimilarity::SameOrder
        ) ?? array_first($mergedGames);
    }

    private function mergeIntoExistingGame(StoredTitle $title, StoredTitle $mergedGame): void
    {
        $method = $this->findMethod($title, $mergedGame);

        if ($method === null) {
            return;
        }

        $this->merge($title, self::idOf($mergedGame), $method);

        // The merged game was without the PlayStation 5 until now, and its pictures are better.
        if (self::isForPlayStation5($title) && !self::isForPlayStation5($mergedGame)) {
            $this->copier->copy(self::idOf($title), self::idOf($mergedGame));
        }
    }

    /**
     * @param non-empty-list<StoredTitle> $versions
     */
    private function mergeIntoNewGame(array $versions): void
    {
        $original = array_find($versions, self::isForPlayStation5(...)) ?? $versions[0];
        $methods = [];

        foreach ($versions as $key => $version) {
            $methods[$key] = $this->findMethod($version, $original);
        }

        $methods = array_filter($methods);

        // One of them is the original itself.
        if (count($methods) < 2) {
            return;
        }

        $mergedGameId = $this->cloner->clone(self::idOf($original));

        foreach ($methods as $key => $method) {
            $this->merge($versions[$key], $mergedGameId, $method);
        }
    }

    /**
     * @return MergeMethod|null null when only a person can tell which trophies belong together
     */
    private function findMethod(StoredTitle $version, StoredTitle $other): ?MergeMethod
    {
        $method = VersionSimilarity::compare($version, $other)->mergeMethod();

        if ($method === null) {
            $this->logger->log(sprintf(
                '%s (%s) was not merged automatically with %s. They have the same trophies in different orders, and '
                    . 'some of the trophies have the same name and text.',
                $version->title['name'] ?? '',
                $version->npCommunicationId,
                $other->npCommunicationId
            ));
        }

        return $method;
    }

    private function merge(StoredTitle $version, int $mergedGameId, MergeMethod $method): void
    {
        $problems = $this->merger->merge(self::idOf($version), $mergedGameId, $method);

        if ($problems !== []) {
            $this->logger->log(sprintf(
                '%s (%s) was merged automatically into the game with id %d. %s',
                $version->title['name'] ?? '',
                $version->npCommunicationId,
                $mergedGameId,
                implode(' ', $problems)
            ));
        }
    }

    private static function idOf(StoredTitle $title): int
    {
        return (int) ($title->title['id'] ?? 0);
    }

    private static function isForPlayStation5(StoredTitle $title): bool
    {
        return Platform::usesPlayStation5Assets((string) ($title->title['platform'] ?? ''));
    }
}
