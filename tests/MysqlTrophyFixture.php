<?php

declare(strict_types=1);

/**
 * Titles, trophies and players for tests against MysqlTestDatabase.
 */
final readonly class MysqlTrophyFixture
{
    public function __construct(public PDO $database)
    {
    }

    /**
     * Adds a title whose stored totals are still zero, as right after its catalog was synchronized.
     *
     * @param array<string, list<string>> $groups trophy types by group id; the order ids run through all groups
     */
    public function addTitle(string $npCommunicationId, array $groups): void
    {
        $this->execute(
            "INSERT INTO trophy_title (np_communication_id, name, detail, icon_url, platform, set_version)
            VALUES (?, ?, '', '', 'PS5', '01.00')",
            [$npCommunicationId, $npCommunicationId]
        );
        $this->execute(
            "INSERT INTO trophy_title_meta (np_communication_id, message) VALUES (?, '')",
            [$npCommunicationId]
        );

        $orderId = 0;
        foreach ($groups as $groupId => $types) {
            $this->execute(
                "INSERT INTO trophy_group (np_communication_id, group_id, name, detail, icon_url) VALUES (?, ?, ?, '', '')",
                [$npCommunicationId, (string) $groupId, (string) $groupId]
            );

            foreach ($types as $type) {
                $this->addTrophy($npCommunicationId, (string) $groupId, $orderId++, $type);
            }
        }
    }

    public function addTrophy(string $npCommunicationId, string $groupId, int $orderId, string $type): void
    {
        $this->execute(
            "INSERT INTO trophy (np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url)
            VALUES (?, ?, ?, 0, ?, ?, '', '')",
            [$npCommunicationId, $groupId, $orderId, $type, "{$type} {$orderId}"]
        );
        $this->execute(
            "INSERT INTO trophy_meta (trophy_id, rarity_name) VALUES (?, 'NONE')",
            [(int) $this->database->lastInsertId()]
        );
    }

    public function setUnobtainable(string $npCommunicationId, int ...$orderIds): void
    {
        foreach ($orderIds as $orderId) {
            $this->execute(
                'UPDATE trophy_meta SET status = 1 WHERE trophy_id = ?',
                [$this->trophyId($npCommunicationId, $orderId)]
            );
        }
    }

    /**
     * Merges every trophy of a title into the trophy with the same order id of the parent.
     */
    public function addMerge(string $childNpCommunicationId, string $parentNpCommunicationId): void
    {
        $this->execute(
            'INSERT INTO trophy_merge (
                child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
            )
            SELECT child.np_communication_id, child.order_id, parent.np_communication_id, parent.order_id
            FROM trophy child
            JOIN trophy parent ON parent.np_communication_id = ? AND parent.order_id = child.order_id
            WHERE child.np_communication_id = ?',
            [$parentNpCommunicationId, $childNpCommunicationId]
        );
    }

    public function addPlayer(string $accountId): void
    {
        $this->execute(
            "INSERT INTO player (account_id, online_id, country, plus, about_me, status) VALUES (?, ?, 'se', 0, '', 0)",
            [$accountId, 'p' . substr($accountId, -15)]
        );
    }

    /**
     * @param array<int, string|null> $earnedDates by order id
     */
    public function earn(string $npCommunicationId, string $accountId, array $earnedDates): void
    {
        foreach ($earnedDates as $orderId => $earnedDate) {
            $this->execute(
                'INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) VALUES (?, ?, ?, 1)',
                [$this->trophyId($npCommunicationId, $orderId), $accountId, $earnedDate]
            );
        }
    }

    public function trophyId(string $npCommunicationId, int $orderId): int
    {
        return (int) $this->fetchValue(
            'SELECT id FROM trophy WHERE np_communication_id = ? AND order_id = ?',
            [$npCommunicationId, $orderId]
        );
    }

    /**
     * @return array<int, list<int|string|null>> date, progress and earned of a player's trophies by order id
     */
    public function fetchTrophies(string $npCommunicationId, string $accountId): array
    {
        return $this->execute(
            'SELECT t.order_id, te.earned_date, te.progress, te.earned
            FROM trophy t
            JOIN trophy_earned te ON te.trophy_id = t.id AND te.account_id = ?
            WHERE t.np_communication_id = ?
            ORDER BY t.order_id',
            [$accountId, $npCommunicationId]
        )->fetchAll(PDO::FETCH_NUM | PDO::FETCH_UNIQUE);
    }

    /**
     * @return list<int|string|null>|null bronze, silver, gold, platinum, progress, last updated date, and the
     *     dates of the first and the last trophy
     */
    public function fetchTitlePlayer(string $npCommunicationId, string $accountId): ?array
    {
        $statement = $this->execute(
            'SELECT bronze, silver, gold, platinum, progress, last_updated_date, first_trophy_date, last_trophy_date
            FROM trophy_title_player WHERE np_communication_id = ? AND account_id = ?',
            [$npCommunicationId, $accountId]
        );

        return $statement->fetch(PDO::FETCH_NUM) ?: null;
    }

    /**
     * @param list<int|string|null> $parameters
     */
    public function fetchValue(string $sql, array $parameters = []): mixed
    {
        return $this->execute($sql, $parameters)->fetchColumn();
    }

    /**
     * @param list<int|string|null> $parameters
     */
    public function execute(string $sql, array $parameters = []): PDOStatement
    {
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement;
    }
}
