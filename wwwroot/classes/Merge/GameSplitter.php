<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\StoredTitle;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;
use PSN100\MergeNpCommunicationId;
use PSN100\ObsoleteGames;
use PSN100\TrophyCalculator;

/**
 * Takes versions out of merged games, so that they are games of their own again.
 */
final readonly class GameSplitter
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const int PLAYERS_PER_STATEMENT = 1000;

    private MergedGames $mergedGames;

    private DecisionCopier $decisionCopier;

    private MergedTrophyCopier $trophyCopier;

    private TrophyCalculator $calculator;

    private ObsoleteGames $obsoleteGames;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->mergedGames = new MergedGames($database);
        $this->decisionCopier = new DecisionCopier($database);
        $this->trophyCopier = new MergedTrophyCopier($database);
        $this->calculator = new TrophyCalculator($database);
        $this->obsoleteGames = new ObsoleteGames($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * Takes out one version, for when it doesn't have the same trophies as the others. The merged game is deleted when
     * only one version would be left in it.
     *
     * @throws MergeException when the game isn't a version of a merged game, or is the only one
     */
    public function split(
        int $versionId,
        SplitOutcome $outcome,
        MergeProgress $progress = new MergeProgress(),
    ): GameSplit {
        $version = $this->mergedGames->findNpCommunicationId($versionId);
        $mergedGame = $this->findMergedGame($version, $versionId);
        $split = function () use ($version, $versionId, $mergedGame, $outcome, $progress): GameSplit {
            $progress->report(5, 'Taking the version out…');
            $this->mergedGames->claim($mergedGame, $version);
            // Somebody else can have taken it out right before.
            $this->findMergedGame($version, $versionId);
            $game = StoredTitle::load($this->database, $mergedGame);
            $gameId = $this->mergedGames->findGameId($mergedGame);
            $others = array_values(array_diff($this->mergedGames->findChildren($mergedGame), [$version]));

            if ($others === []) {
                throw new MergeException(sprintf(
                    'Game %d is the only version of game %d. Delete the merged game instead.',
                    $versionId,
                    $gameId
                ));
            }

            if (count($others) === 1) {
                $this->removeAll($mergedGame, $progress);
                $this->deleteTitle($game);
                $split = new GameSplit($gameId, $this->mergedGames->findGameId($others[0]));
            } else {
                $split = new GameSplit($gameId, null, $this->removeOne($version, $game, $others, $progress));
                $this->changelog->add(ChangelogEntryType::GAME_RESET, $versionId, $gameId);
            }

            $this->saveOutcome($versionId, $split, $outcome);

            return $split;
        };

        return DatabaseTransaction::runUntilDone($this->database, $split, $this->sleeper);
    }

    /**
     * Takes out all versions. They can be merged into the same game again.
     *
     * @throws MergeException when it isn't a merged game
     */
    public function reset(int $gameId, MergeProgress $progress = new MergeProgress()): void
    {
        $mergedGame = $this->requireMergedGame($gameId);
        $reset = function () use ($gameId, $mergedGame, $progress): void {
            $this->mergedGames->claim($mergedGame);
            $this->removeAll($mergedGame, $progress);
            $query = $this->database->prepare(
                'UPDATE trophy_title_meta
                SET owners = 0, owners_completed = 0
                WHERE np_communication_id = :np_communication_id'
            );
            $query->bindValue(':np_communication_id', $mergedGame, PDO::PARAM_STR);
            $query->execute();
            $this->changelog->add(ChangelogEntryType::GAME_RESET, $gameId);
        };
        DatabaseTransaction::runUntilDone($this->database, $reset, $this->sleeper);
    }

    /**
     * Takes out all versions, and deletes the merged game.
     *
     * @return list<int> the obsolete games that have no replacement now, because it was this one
     * @throws MergeException when it isn't a merged game
     */
    public function delete(int $gameId, MergeProgress $progress = new MergeProgress()): array
    {
        $mergedGame = $this->requireMergedGame($gameId);
        $delete = function () use ($gameId, $mergedGame, $progress): array {
            $this->mergedGames->claim($mergedGame);
            $this->removeAll($mergedGame, $progress);
            $this->deleteTitle(StoredTitle::load($this->database, $mergedGame));

            return $this->obsoleteGames->moveReplacement($gameId);
        };

        return DatabaseTransaction::runUntilDone($this->database, $delete, $this->sleeper);
    }

    private function findMergedGame(string $version, int $versionId): string
    {
        return $this->mergedGames->findParent($version)
            ?? throw new MergeException(sprintf('Game %d is not a version of a merged game.', $versionId));
    }

    private function requireMergedGame(int $gameId): string
    {
        $npCommunicationId = $this->mergedGames->findNpCommunicationId($gameId);

        return MergeNpCommunicationId::matches($npCommunicationId)
            ? $npCommunicationId
            : throw new MergeException(sprintf('Game %d is not a merged game.', $gameId));
    }

    /**
     * @param list<string> $others the versions that stay
     * @return list<string> the names of the trophies that only the version had
     */
    private function removeOne(string $version, StoredTitle $game, array $others, MergeProgress $progress): array
    {
        $mergedGame = $game->npCommunicationId;
        $connections = $this->disconnect($version, $mergedGame);
        $this->mergedGames->removePlatforms($version, $mergedGame);
        $unusedTrophies = array_diff_key(
            array_intersect_key($game->trophies, array_flip($connections)),
            array_flip($this->mergedGames->findConnectedTrophies($mergedGame))
        );
        $this->deleteTrophies($mergedGame, $unusedTrophies);
        $this->trophyCopier->takeBack(
            $version,
            $mergedGame,
            array_diff($connections, array_keys($unusedTrophies)),
            $progress->countSteps(5, 60, 'Taking back the trophies of the players…')
        );
        $this->calculator->recalculateTitle($mergedGame);
        $this->updatePlayers($version, $mergedGame, $others, $progress);

        return array_map(strval(...), array_column($unusedTrophies, 'name'));
    }

    private function removeAll(string $mergedGame, MergeProgress $progress): void
    {
        foreach ($this->mergedGames->findChildren($mergedGame) as $version) {
            $this->disconnect($version, $mergedGame);
        }

        $query = $this->database->prepare('SELECT id FROM trophy WHERE np_communication_id = :np_communication_id');
        $query->bindValue(':np_communication_id', $mergedGame, PDO::PARAM_STR);
        $query->execute();
        $this->deleteEarnedTrophies(
            array_values(array_map(intval(...), $query->fetchAll(PDO::FETCH_COLUMN))),
            $progress->countSteps(5, 90, 'Deleting the trophies of the players…')
        );
        $this->deleteRows('trophy_title_player', $mergedGame);
    }

    /**
     * @return array<int, int> the connections that the version had
     */
    private function disconnect(string $version, string $mergedGame): array
    {
        $this->decisionCopier->copy($version, $mergedGame);

        return $this->mergedGames->disconnect($version);
    }

    private function deleteTitle(StoredTitle $game): void
    {
        // The other tables that have something about the title follow it.
        foreach (['trophy', 'trophy_group', 'trophy_title'] as $table) {
            $this->deleteRows($table, $game->npCommunicationId);
        }

        $this->changelog->add(
            ChangelogEntryType::GAME_DELETE,
            (int) ($game->title['id'] ?? 0),
            extra: (string) ($game->title['name'] ?? '')
        );
    }

    private function deleteRows(string $table, string $npCommunicationId): void
    {
        $query = $this->database->prepare("DELETE FROM {$table} WHERE np_communication_id = :np_communication_id");
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Deletes trophies from a merged game, and the groups that have no others.
     *
     * @param array<array<string, int|string|null>> $trophies
     */
    private function deleteTrophies(string $mergedGame, array $trophies): void
    {
        if ($trophies === []) {
            return;
        }

        $trophyIds = array_map(intval(...), array_column($trophies, 'id'));
        $this->deleteEarnedTrophies($trophyIds);
        $placeholders = implode(', ', array_fill(0, count($trophyIds), '?'));
        $query = $this->database->prepare("DELETE FROM trophy WHERE id IN ({$placeholders})");
        $query->execute($trophyIds);

        $groupIds = array_values(array_unique(array_column($trophies, 'group_id')));
        $placeholders = implode(', ', array_fill(0, count($groupIds), '?'));
        $query = $this->database->prepare(
            "DELETE tg
            FROM trophy_group tg
            LEFT JOIN trophy t ON t.np_communication_id = tg.np_communication_id AND t.group_id = tg.group_id
            WHERE tg.np_communication_id = ? AND tg.group_id IN ({$placeholders}) AND t.id IS NULL"
        );
        $query->execute([$mergedGame, ...$groupIds]);
    }

    /**
     * @param list<int> $trophyIds
     * @param (\Closure(int, int): void)|null $onProgress receives the number of trophies done and in total
     */
    private function deleteEarnedTrophies(array $trophyIds, ?\Closure $onProgress = null): void
    {
        $query = $this->database->prepare('DELETE FROM trophy_earned WHERE trophy_id = :trophy_id');

        foreach ($trophyIds as $index => $trophyId) {
            $query->bindValue(':trophy_id', $trophyId, PDO::PARAM_INT);
            $query->execute();

            if ($onProgress !== null) {
                $onProgress($index + 1, count($trophyIds));
            }
        }
    }

    /**
     * The version's players only keep the merged game when they have another version too.
     *
     * @param list<string> $others the versions that stay
     */
    private function updatePlayers(string $version, string $mergedGame, array $others, MergeProgress $progress): void
    {
        $placeholders = implode(', ', array_fill(0, count($others), '?'));
        $query = $this->database->prepare(
            "SELECT version.account_id, MAX(other.last_updated_date)
            FROM trophy_title_player version
            JOIN trophy_title_player other ON other.account_id = version.account_id
            WHERE version.np_communication_id = ? AND other.np_communication_id IN ({$placeholders})
            GROUP BY version.account_id"
        );
        $query->execute([$version, ...$others]);
        /** @var array<int|string, string> $lastUpdatedDates */
        $lastUpdatedDates = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $this->calculator->recalculatePlayers(
            $mergedGame,
            $lastUpdatedDates,
            $progress->countSteps(60, 90, 'Updating the players…')
        );

        $query = $this->database->prepare(
            'SELECT account_id FROM trophy_title_player WHERE np_communication_id = :version'
        );
        $query->bindValue(':version', $version, PDO::PARAM_STR);
        $query->execute();
        $accountIds = array_diff($query->fetchAll(PDO::FETCH_COLUMN), array_keys($lastUpdatedDates));

        foreach (array_chunk($accountIds, self::PLAYERS_PER_STATEMENT) as $batch) {
            $placeholders = implode(', ', array_fill(0, count($batch), '?'));
            $query = $this->database->prepare(
                "DELETE FROM trophy_title_player WHERE np_communication_id = ? AND account_id IN ({$placeholders})"
            );
            $query->execute([$mergedGame, ...$batch]);
        }
    }

    private function saveOutcome(int $versionId, GameSplit $split, SplitOutcome $outcome): void
    {
        $restId = $split->lastVersionId ?? $split->mergedGameId;
        $replacementIds = match ($outcome) {
            SplitOutcome::VersionIsObsolete => [$restId],
            SplitOutcome::OthersAreObsolete => [$versionId],
            SplitOutcome::BothCount => [$restId, $versionId],
        };

        // Other games can have had the merged game as their replacement.
        if ($split->lastVersionId !== null || $outcome === SplitOutcome::OthersAreObsolete) {
            $this->obsoleteGames->moveReplacement($split->mergedGameId, ...$replacementIds);
        }

        match ($outcome) {
            SplitOutcome::VersionIsObsolete => $this->obsoleteGames->add($versionId, $restId),
            SplitOutcome::OthersAreObsolete => $this->obsoleteGames->add($restId, $versionId),
            SplitOutcome::BothCount => null,
        };
    }
}
