<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PDO;
use PSN100\Catalog\CatalogWriter;
use PSN100\Catalog\StoredTitle;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\DatabaseTransaction;
use PSN100\MergeNpCommunicationId;

/**
 * Makes a new merged game, which begins as a copy of one of its versions. All of the versions are merged into it
 * afterwards, also the one that it was copied from.
 */
final readonly class GameCloner
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private MergedGames $mergedGames;

    private CatalogWriter $writer;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = self::DEFAULT_SLEEPER)
    {
        $this->mergedGames = new MergedGames($database);
        $this->writer = new CatalogWriter($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * @return int the id of the new game
     * @throws MergeException when there is no such game, or it is merged already
     */
    public function clone(int $gameId): int
    {
        $npCommunicationId = $this->mergedGames->findNpCommunicationId($gameId);

        if (MergeNpCommunicationId::matches($npCommunicationId)) {
            throw new MergeException("Can't clone an already cloned game.");
        }

        if (StoredTitle::load($this->database, $npCommunicationId)->isMerged()) {
            throw new MergeException('The game is already merged into another one.');
        }

        $clone = function () use ($gameId, $npCommunicationId): int {
            $cloneId = $this->cloneTitle($gameId);
            $this->cloneTitleMeta($npCommunicationId, MergeNpCommunicationId::forGameId($cloneId));
            $this->cloneGroupsAndTrophies($npCommunicationId, MergeNpCommunicationId::forGameId($cloneId));
            $this->cloneHistory($gameId, $cloneId);
            $this->changelog->add(ChangelogEntryType::GAME_CLONE, $gameId, $cloneId);

            return $cloneId;
        };

        return DatabaseTransaction::runUntilDone($this->database, $clone, $this->sleeper);
    }

    /**
     * The clone is named after its id, and MySQL only gives it one when the row is inserted.
     */
    private function cloneTitle(int $gameId): int
    {
        $query = $this->database->prepare(
            'INSERT INTO trophy_title (
                np_communication_id, name, detail, icon_url, platform, bronze, silver, gold, platinum, set_version
            )
            SELECT :temporary_np_communication_id, name, detail, icon_url, platform, bronze, silver, gold, platinum,
                set_version
            FROM trophy_title
            WHERE id = :id'
        );
        $query->bindValue(':temporary_np_communication_id', bin2hex(random_bytes(6)), PDO::PARAM_STR);
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();
        $cloneId = (int) $this->database->lastInsertId();

        $query = $this->database->prepare(
            'UPDATE trophy_title SET np_communication_id = :np_communication_id WHERE id = :id'
        );
        $query->bindValue(':np_communication_id', MergeNpCommunicationId::forGameId($cloneId), PDO::PARAM_STR);
        $query->bindValue(':id', $cloneId, PDO::PARAM_INT);
        $query->execute();

        return $cloneId;
    }

    private function cloneTitleMeta(string $npCommunicationId, string $cloneNpCommunicationId): void
    {
        $query = $this->database->prepare(
            'INSERT INTO trophy_title_meta (
                np_communication_id, owners, difficulty, message, status, recent_players, owners_completed,
                obsolete_ids, rarity_points, in_game_rarity_points
            )
            SELECT :clone, owners, difficulty, message, status, recent_players, owners_completed, obsolete_ids,
                rarity_points, in_game_rarity_points
            FROM trophy_title_meta
            WHERE np_communication_id = :original'
        );
        $query->bindValue(':clone', $cloneNpCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':original', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        if ($query->rowCount() === 0) {
            $this->writer->insertTitleMeta($cloneNpCommunicationId);
        }
    }

    private function cloneGroupsAndTrophies(string $npCommunicationId, string $cloneNpCommunicationId): void
    {
        $this->copyRows(
            'INSERT INTO trophy_group (
                np_communication_id, group_id, name, detail, icon_url, bronze, silver, gold, platinum
            )
            SELECT :clone, group_id, name, detail, icon_url, bronze, silver, gold, platinum
            FROM trophy_group
            WHERE np_communication_id = :original',
            $npCommunicationId,
            $cloneNpCommunicationId
        );
        $this->copyRows(
            'INSERT INTO trophy (
                np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url, progress_target_value,
                reward_name, reward_image_url
            )
            SELECT :clone, group_id, order_id, hidden, type, name, detail, icon_url, progress_target_value,
                reward_name, reward_image_url
            FROM trophy
            WHERE np_communication_id = :original',
            $npCommunicationId,
            $cloneNpCommunicationId
        );
        $this->copyRows(
            'INSERT INTO trophy_meta (
                trophy_id, status, owners, rarity_percent, rarity_point, rarity_name, in_game_rarity_percent,
                in_game_rarity_point, in_game_rarity_name
            )
            SELECT clone.id, tm.status, tm.owners, tm.rarity_percent, tm.rarity_point, tm.rarity_name,
                tm.in_game_rarity_percent, tm.in_game_rarity_point, tm.in_game_rarity_name
            FROM trophy original
            JOIN trophy_meta tm ON tm.trophy_id = original.id
            JOIN trophy clone ON clone.np_communication_id = :clone AND clone.order_id = original.order_id
            WHERE original.np_communication_id = :original',
            $npCommunicationId,
            $cloneNpCommunicationId
        );
    }

    private function cloneHistory(int $gameId, int $cloneId): void
    {
        $query = $this->database->prepare(
            'SELECT id FROM trophy_title_history WHERE trophy_title_id = :id ORDER BY id'
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        foreach ($query->fetchAll(PDO::FETCH_COLUMN) as $historyId) {
            $this->copyRows(
                'INSERT INTO trophy_title_history (trophy_title_id, detail, icon_url, set_version, discovered_at)
                SELECT :clone, detail, icon_url, set_version, discovered_at
                FROM trophy_title_history
                WHERE id = :original',
                (int) $historyId,
                $cloneId
            );
            $cloneHistoryId = (int) $this->database->lastInsertId();
            $this->copyRows(
                'INSERT INTO trophy_group_history (title_history_id, group_id, name, detail, icon_url)
                SELECT :clone, group_id, name, detail, icon_url
                FROM trophy_group_history
                WHERE title_history_id = :original',
                (int) $historyId,
                $cloneHistoryId
            );
            $this->copyRows(
                'INSERT INTO trophy_history (
                    title_history_id, group_id, order_id, name, detail, icon_url, progress_target_value
                )
                SELECT :clone, group_id, order_id, name, detail, icon_url, progress_target_value
                FROM trophy_history
                WHERE title_history_id = :original',
                (int) $historyId,
                $cloneHistoryId
            );
        }
    }

    private function copyRows(string $sql, int|string $original, int|string $clone): void
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':original', $original, is_int($original) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $query->bindValue(':clone', $clone, is_int($clone) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $query->execute();
    }
}
