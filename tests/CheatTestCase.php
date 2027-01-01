<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';

use PSN100\PlayerStatus;

/**
 * Cheat rules, and players who have earned the trophies that they are about.
 */
abstract class CheatTestCase extends MysqlTestCase
{
    /**
     * @param array<string, int|string|null> $columns
     */
    protected function insertRule(array $columns): int
    {
        return $this->fixture->insert('cheat_rule', $columns);
    }

    protected function addGame(int $id, string $npCommunicationId, string $name): void
    {
        $this->fixture->addGame($npCommunicationId, ['id' => $id, 'name' => $name]);
    }

    protected function addPlayer(int $accountId, string $onlineId, PlayerStatus $status = PlayerStatus::NORMAL): void
    {
        $this->fixture->addPlayer((string) $accountId, ['online_id' => $onlineId, 'status' => $status->value]);
    }

    /**
     * @return int its id, also when it was there already
     */
    protected function addTrophy(string $npCommunicationId, int $orderId): int
    {
        return $this->fixture->trophyId($npCommunicationId, $orderId)
            ?: $this->fixture->addTrophy($npCommunicationId, 'default', $orderId, 'bronze');
    }

    /**
     * @param array<int, string|null> $earnedDates by order id
     */
    protected function addProgress(
        int $accountId,
        string $npCommunicationId,
        array $earnedDates,
        bool $isEarned = true,
    ): void {
        $this->fixture->addProgress($npCommunicationId, (string) $accountId);

        foreach ($earnedDates as $orderId => $earnedDate) {
            $this->fixture->insert('trophy_earned', [
                'trophy_id' => $this->addTrophy($npCommunicationId, $orderId),
                'account_id' => $accountId,
                'earned_date' => $earnedDate,
                'earned' => (int) $isEarned,
            ]);
        }
    }

    protected function fetchStatus(int $accountId): PlayerStatus
    {
        return PlayerStatus::from((int) $this->fixture->fetchValue(
            'SELECT status FROM player WHERE account_id = ?',
            [$accountId]
        ));
    }

    protected function fetchLog(): string
    {
        return implode("\n", $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }
}
