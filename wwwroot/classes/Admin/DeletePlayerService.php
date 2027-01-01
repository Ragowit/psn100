<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\DatabaseTransaction;

/**
 * Deletes everything that is saved about a player.
 */
final readonly class DeletePlayerService
{
    /** The tables where nothing about the player is ever kept. */
    private const array TABLES = ['player', 'trophy_earned', 'trophy_title_player', 'player_ranking', 'player_report'];

    /** What a player is tagged as a cheater for, as long as the rule is turned on. */
    private const string TAGGING_RULES = "SELECT id FROM cheat_rule WHERE is_active = 1 AND mode = 'auto'";

    public function __construct(private PDO $database)
    {
    }

    /**
     * @return array{account_id: string, online_id: string}|null
     */
    public function findPlayerByAccountId(string $accountId): ?array
    {
        return $this->findPlayer('account_id = ?', $accountId);
    }

    /**
     * @return array{account_id: string, online_id: string}|null
     */
    public function findPlayerByOnlineId(string $onlineId): ?array
    {
        return $this->findPlayer('online_id = ?', $onlineId);
    }

    /**
     * With $optOut the player is also remembered as opted out, so later scans don't add them
     * again. That, or $keepCheatRecord, keeps the record of why the player is tagged as a
     * cheater: a flag set by hand and the findings of auto rules. Being deleted and added again
     * must not clear the tag, even if the games are hidden by then.
     *
     * @return array<string, int> number of deleted rows by table
     */
    public function deletePlayerByAccountId(
        string $accountId,
        bool $optOut = false,
        bool $keepCheatRecord = false,
    ): array {
        return DatabaseTransaction::run(
            $this->database,
            function () use ($accountId, $optOut, $keepCheatRecord): array {
                $counts = $this->deleteRows($accountId, $keepCheatRecord || $optOut);

                if ($optOut) {
                    $this->rememberOptOut($accountId);
                }

                return $counts;
            }
        );
    }

    /**
     * @return array{account_id: string, online_id: string}|null
     */
    private function findPlayer(string $condition, string $value): ?array
    {
        $query = $this->database->prepare("SELECT account_id, online_id FROM player WHERE {$condition}");
        $query->execute([$value]);

        /** @var array{account_id: int|string, online_id: string}|false $player */
        $player = $query->fetch(PDO::FETCH_ASSOC);

        return $player === false
            ? null
            : ['account_id' => (string) $player['account_id'], 'online_id' => $player['online_id']];
    }

    /**
     * @return array<string, int> number of deleted rows by table
     */
    private function deleteRows(string $accountId, bool $keepCheatRecord): array
    {
        $player = $this->findPlayerByAccountId($accountId);
        $counts = [];

        foreach (self::TABLES as $table) {
            $counts[$table] = $this->delete($table, 'account_id = ?', $accountId);
        }

        if ($keepCheatRecord) {
            $counts['player_cheat_finding'] = $this->delete(
                'player_cheat_finding',
                'account_id = ? AND rule_id NOT IN (' . self::TAGGING_RULES . ')',
                $accountId
            );
        } else {
            $counts['player_cheat_finding'] = $this->delete('player_cheat_finding', 'account_id = ?', $accountId);
            $counts['player_cheat_manual_flag'] = $this->delete(
                'player_cheat_manual_flag',
                'account_id = ?',
                $accountId
            );
        }

        $counts['player_queue'] = $player === null
            ? 0
            : $this->delete('player_queue', 'online_id = ?', $player['online_id']);
        $counts['log'] = $this->delete('log', 'message LIKE ?', "%({$accountId})%");

        return $counts;
    }

    private function delete(string $table, string $condition, string $value): int
    {
        $statement = $this->database->prepare("DELETE FROM {$table} WHERE {$condition}");
        $statement->execute([$value]);

        return $statement->rowCount();
    }

    private function rememberOptOut(string $accountId): void
    {
        $statement = $this->database->prepare(
            'INSERT INTO player_opt_out (account_id) VALUES (?)
            ON DUPLICATE KEY UPDATE account_id = player_opt_out.account_id'
        );
        $statement->execute([$accountId]);
    }
}
