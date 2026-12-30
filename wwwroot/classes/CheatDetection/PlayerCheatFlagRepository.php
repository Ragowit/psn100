<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PDO;
use PSN100\PlayerStatus;

/**
 * Changes a player's cheater status and keeps track of manual flags.
 */
final readonly class PlayerCheatFlagRepository
{
    private const string REQUEUE_IP_ADDRESS = '127.0.0.1';

    public function __construct(
        private PDO $database,
    ) {
    }

    #[\NoDiscard]
    public function isFlagged(string $accountId): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1 FROM player WHERE account_id = :account_id AND `status` = :flagged_status'
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchColumn() !== false;
    }

    /**
     * Flags the player unless already flagged. Returns true when the status changed.
     */
    public function flag(int $accountId): bool
    {
        $flaggedStatus = PlayerStatus::FLAGGED->value;

        $statement = $this->database->prepare(
            "UPDATE player
            SET `status` = {$flaggedStatus},
                rank_last_week = 0,
                rarity_rank_last_week = 0,
                in_game_rarity_rank_last_week = 0,
                rank_country_last_week = 0,
                rarity_rank_country_last_week = 0,
                in_game_rarity_rank_country_last_week = 0
            WHERE account_id = :account_id
                AND `status` != {$flaggedStatus}"
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    /**
     * Flags a player who was added again after being deleted, if DeletePlayerService kept a
     * record of the flag. Only new rows are changed: later on the flag is already up to date.
     */
    public function restoreFlag(string $accountId): void
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            UPDATE player
            SET `status` = :flagged_status
            WHERE account_id = :account_id
                AND `status` = :new_status
                AND (
                    EXISTS (
                        SELECT 1
                        FROM player_cheat_manual_flag m
                        WHERE m.account_id = player.account_id
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM player_cheat_finding f
                        JOIN cheat_rule r ON r.id = f.rule_id
                        WHERE f.account_id = player.account_id
                            AND r.is_active = 1
                            AND r.mode = 'auto'
                    )
                )
            SQL
        );
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->bindValue(':new_status', PlayerStatus::NEW_PLAYER->value, PDO::PARAM_INT);
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->execute();
    }

    /**
     * Unflags the player and queues a rescan so status and ranks are recalculated.
     * Never unflags a manually flagged player: the manual marker is re-checked in
     * the same statement, which on MySQL also locks it against a concurrent
     * manual flag. Returns true when the status changed.
     */
    public function unflag(int $accountId, string $onlineId): bool
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            UPDATE player
            SET `status` = :normal_status
            WHERE account_id = :account_id
                AND `status` = :flagged_status
                AND NOT EXISTS (
                    SELECT 1
                    FROM player_cheat_manual_flag m
                    WHERE m.account_id = player.account_id
                )
            SQL
        );
        $statement->bindValue(':normal_status', PlayerStatus::NORMAL->value, PDO::PARAM_INT);
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        if ($statement->rowCount() === 0) {
            return false;
        }

        $queue = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_queue (online_id, ip_address)
            SELECT :online_id, :ip_address
            WHERE NOT EXISTS (SELECT 1 FROM player_queue WHERE online_id = :existing_online_id)
            SQL
        );
        $queue->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $queue->bindValue(':ip_address', self::REQUEUE_IP_ADDRESS, PDO::PARAM_STR);
        $queue->bindValue(':existing_online_id', $onlineId, PDO::PARAM_STR);
        $queue->execute();

        return true;
    }

    public function markManual(int $accountId, string $note = ''): void
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_cheat_manual_flag (account_id, note)
            SELECT :account_id, :note
            WHERE NOT EXISTS (SELECT 1 FROM player_cheat_manual_flag WHERE account_id = :existing_account_id)
            SQL
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->bindValue(':note', $note, PDO::PARAM_STR);
        $statement->bindValue(':existing_account_id', $accountId, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Marks every flagged player that no active auto rule explains as manually
     * flagged. Review findings do not count: review rules never flag anyone.
     * Only correct right after all rules have been applied (see the backfill script).
     */
    public function markUnmatchedFlaggedPlayersAsManual(string $note): int
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_cheat_manual_flag (account_id, note)
            SELECT p.account_id, :note
            FROM player p
            WHERE
                p.status = :flagged_status
                AND NOT EXISTS (
                    SELECT 1
                    FROM player_cheat_finding f
                    JOIN cheat_rule r ON r.id = f.rule_id
                    WHERE f.account_id = p.account_id
                        AND r.is_active = 1
                        AND r.mode = 'auto'
                )
                AND NOT EXISTS (SELECT 1 FROM player_cheat_manual_flag m WHERE m.account_id = p.account_id)
            SQL
        );
        $statement->bindValue(':note', $note, PDO::PARAM_STR);
        $statement->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount();
    }
}
