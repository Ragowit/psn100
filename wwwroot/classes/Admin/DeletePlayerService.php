<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use RuntimeException;
use Throwable;

final readonly class DeletePlayerService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @return array{account_id: string, online_id: ?string}|null
     */
    public function findPlayerByAccountId(string $accountId): ?array
    {
        $query = $this->database->prepare('SELECT account_id, online_id FROM player WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        /** @var array{account_id: int|string, online_id: string|null}|false $player */
        $player = $query->fetch(PDO::FETCH_ASSOC);

        if ($player === false) {
            return null;
        }

        return [
            'account_id' => (string) $player['account_id'],
            'online_id' => isset($player['online_id']) ? (string) $player['online_id'] : null,
        ];
    }

    /**
     * @return array{account_id: string, online_id: ?string}|null
     */
    public function findPlayerByOnlineId(string $onlineId): ?array
    {
        $query = $this->database->prepare('SELECT account_id, online_id FROM player WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        /** @var array{account_id: int|string, online_id: string|null}|false $player */
        $player = $query->fetch(PDO::FETCH_ASSOC);

        if ($player === false) {
            return null;
        }

        return [
            'account_id' => (string) $player['account_id'],
            'online_id' => isset($player['online_id']) ? (string) $player['online_id'] : null,
        ];
    }

    /**
     * With $optOut the player is also remembered as opted out, so later scans don't add them
     * again. A cheater flag set by hand is then kept, because opting out and in again must
     * not clear it.
     *
     * @return array<string, int>
     */
    public function deletePlayerByAccountId(string $accountId, bool $optOut = false): array
    {
        if (!$this->database->beginTransaction()) {
            throw new RuntimeException('Failed to start database transaction.');
        }

        $skipTrophyCountEnabled = false;

        try {
            $player = $this->findPlayerByAccountId($accountId);
            $onlineId = $player['online_id'] ?? null;

            // Avoid one player.trophy_count_npwr UPDATE per deleted NPWR row; the player
            // row is deleted in this same transaction. Session var is honored by the
            // trophy_earned triggers (see database/psn100.sql).
            $skipTrophyCountEnabled = $this->setSkipTrophyCountTriggers(true);

            $counts = [];
            $counts['trophy_earned'] = $this->deleteByAccountId(
                'DELETE FROM trophy_earned WHERE account_id = :account_id',
                $accountId
            );
            $counts['trophy_group_player'] = $this->deleteByAccountId(
                'DELETE FROM trophy_group_player WHERE account_id = :account_id',
                $accountId
            );
            $counts['trophy_title_player'] = $this->deleteByAccountId(
                'DELETE FROM trophy_title_player WHERE account_id = :account_id',
                $accountId
            );
            $counts['player_ranking'] = $this->deleteByAccountId(
                'DELETE FROM player_ranking WHERE account_id = :account_id',
                $accountId
            );
            $counts['player_report'] = $this->deleteByAccountId(
                'DELETE FROM player_report WHERE account_id = :account_id',
                $accountId
            );
            $counts['player_cheat_finding'] = $this->deleteByAccountId(
                'DELETE FROM player_cheat_finding WHERE account_id = :account_id',
                $accountId
            );
            if (!$optOut) {
                $counts['player_cheat_manual_flag'] = $this->deleteByAccountId(
                    'DELETE FROM player_cheat_manual_flag WHERE account_id = :account_id',
                    $accountId
                );
            }
            $counts['player_queue'] = $onlineId !== null && $onlineId !== ''
                ? $this->deleteByOnlineId('DELETE FROM player_queue WHERE online_id = :online_id', $onlineId)
                : 0;
            $counts['player'] = $this->deleteByAccountId(
                'DELETE FROM player WHERE account_id = :account_id',
                $accountId
            );
            $counts['log'] = $this->deleteLogMessagesForAccountId($accountId);

            if ($optOut) {
                $this->rememberOptOut($accountId);
            }

            $this->database->commit();

            return $counts;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw new RuntimeException('Failed to delete player data.', 0, $exception);
        } finally {
            if ($skipTrophyCountEnabled) {
                $this->setSkipTrophyCountTriggers(false);
            }
        }
    }

    private function rememberOptOut(string $accountId): void
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_opt_out (account_id)
            SELECT :account_id
            WHERE NOT EXISTS (SELECT 1 FROM player_opt_out WHERE account_id = :existing_account_id)
            SQL
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->bindValue(':existing_account_id', $accountId, PDO::PARAM_STR);
        $statement->execute();
    }

    private function setSkipTrophyCountTriggers(bool $enabled): bool
    {
        if ($this->database->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return false;
        }

        $this->database->exec('SET @psn100_skip_trophy_count = ' . ($enabled ? '1' : '0'));

        return true;
    }

    private function deleteLogMessagesForAccountId(string $accountId): int
    {
        $statement = $this->database->prepare(
            'DELETE FROM log WHERE message LIKE :pattern_parentheses'
        );
        $statement->bindValue(':pattern_parentheses', '%(' . $accountId . ')%', PDO::PARAM_STR);
        $statement->execute();

        return (int) $statement->rowCount();
    }

    private function deleteByAccountId(string $sql, string $accountId): int
    {
        $statement = $this->database->prepare($sql);
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $statement->execute();

        return (int) $statement->rowCount();
    }

    private function deleteByOnlineId(string $sql, string $onlineId): int
    {
        $statement = $this->database->prepare($sql);
        $statement->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $statement->execute();

        return (int) $statement->rowCount();
    }
}
