<?php

declare(strict_types=1);

/**
 * Titles, trophies and players for tests against MysqlTestDatabase.
 */
final readonly class MysqlTrophyFixture
{
    /** What the columns without a default are, when a test doesn't say anything about them. */
    private const array ORDINARY_VALUES = [
        'cheat_rule' => ['rule_type' => 'unobtainable', 'label' => '', 'order_id' => 0, 'mode' => 'auto', 'note' => ''],
        'igdb_game' => ['name' => 'Game', 'url' => '', 'igdb_updated_at' => '2026-01-01 00:00:00'],
        'player' => ['country' => 'se', 'plus' => 0, 'about_me' => ''],
        'player_queue' => ['ip_address' => '127.0.0.1'],
        'player_ranking' => [
            'ranking' => 1,
            'ranking_country' => 1,
            'rarity_ranking' => 1,
            'rarity_ranking_country' => 1,
            'in_game_rarity_ranking' => 1,
            'in_game_rarity_ranking_country' => 1,
        ],
        'player_report' => ['ip_address' => '127.0.0.1', 'explanation' => ''],
        'setting' => ['refresh_token' => '', 'npsso' => ''],
        'trophy' => ['hidden' => 0, 'detail' => '', 'icon_url' => ''],
        'trophy_group' => ['detail' => '', 'icon_url' => ''],
        'trophy_meta' => ['rarity_name' => 'NONE'],
        'trophy_title' => ['detail' => '', 'icon_url' => '', 'platform' => 'PS5', 'set_version' => '01.00'],
        'trophy_title_meta' => ['message' => ''],
        'trophy_title_player' => [
            'bronze' => 0,
            'silver' => 0,
            'gold' => 0,
            'platinum' => 0,
            'progress' => 0,
            'last_updated_date' => '2026-01-01 00:00:00',
        ],
    ];

    public function __construct(public PDO $database)
    {
    }

    /**
     * Adds a row, with ordinary values in the columns that must have one and aren't given.
     *
     * @param array<string, int|float|string|null> $columns
     * @return int its id, if the table numbers its rows
     */
    public function insert(string $table, array $columns): int
    {
        $columns += self::ORDINARY_VALUES[$table] ?? [];
        $this->execute(
            sprintf(
                'INSERT INTO %s (%s) VALUES (%s)',
                $table,
                implode(', ', array_keys($columns)),
                implode(', ', array_fill(0, count($columns), '?'))
            ),
            array_values($columns)
        );

        return (int) $this->database->lastInsertId();
    }

    /**
     * Adds a title without trophies. Its name is its NP communication ID unless it is given.
     *
     * @param array<string, int|float|string|null> $columns of trophy_title
     * @param array<string, int|float|string|null> $meta columns of trophy_title_meta
     */
    public function addGame(string $npCommunicationId, array $columns = [], array $meta = []): int
    {
        $id = $this->insert('trophy_title', [
            'np_communication_id' => $npCommunicationId,
            'name' => $npCommunicationId,
            ...$columns,
        ]);
        $this->insert('trophy_title_meta', ['np_communication_id' => $npCommunicationId, ...$meta]);

        return $id;
    }

    /**
     * Adds a title whose stored totals are still zero, as right after its catalog was synchronized.
     *
     * @param array<string, list<string>> $groups trophy types by group id; the order ids run through all groups
     */
    public function addTitle(string $npCommunicationId, array $groups): void
    {
        $this->addGame($npCommunicationId);

        $orderId = 0;
        foreach ($groups as $groupId => $types) {
            $this->insert('trophy_group', [
                'np_communication_id' => $npCommunicationId,
                'group_id' => (string) $groupId,
                'name' => (string) $groupId,
            ]);

            foreach ($types as $type) {
                $this->addTrophy($npCommunicationId, (string) $groupId, $orderId++, $type);
            }
        }
    }

    /**
     * Adds a trophy. Its name is its type and order id unless it is given.
     *
     * @param array<string, int|float|string|null> $columns of trophy
     * @param array<string, int|float|string|null> $meta columns of trophy_meta
     */
    public function addTrophy(
        string $npCommunicationId,
        string $groupId,
        int $orderId,
        string $type,
        array $columns = [],
        array $meta = [],
    ): int {
        $id = $this->insert('trophy', [
            'np_communication_id' => $npCommunicationId,
            'group_id' => $groupId,
            'order_id' => $orderId,
            'type' => $type,
            'name' => "{$type} {$orderId}",
            ...$columns,
        ]);
        $this->insert('trophy_meta', ['trophy_id' => $id, ...$meta]);

        return $id;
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

    /**
     * @param array<string, int|float|string|null> $columns of player
     */
    public function addPlayer(string $accountId, array $columns = []): void
    {
        $this->insert('player', [
            'account_id' => $accountId,
            'online_id' => 'p' . substr($accountId, -15),
            'status' => 0,
            ...$columns,
        ]);
    }

    /**
     * Adds what a player has in a title, which is nothing unless it is given.
     *
     * @param array<string, int|float|string|null> $columns of trophy_title_player
     */
    public function addProgress(string $npCommunicationId, string $accountId, array $columns = []): void
    {
        $this->insert('trophy_title_player', [
            'np_communication_id' => $npCommunicationId,
            'account_id' => $accountId,
            ...$columns,
        ]);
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
