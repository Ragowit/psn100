<?php

declare(strict_types=1);

/**
 * In-memory SQLite schema shared by the cheat detection tests.
 */
final class CheatDetectionTestDatabase
{
    public static function create(): PDO
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $database->exec(
            <<<SQL
            CREATE TABLE player (
                account_id INTEGER PRIMARY KEY,
                online_id TEXT NOT NULL,
                status INTEGER NOT NULL DEFAULT 0,
                rank_last_week INTEGER NOT NULL DEFAULT 0,
                rarity_rank_last_week INTEGER NOT NULL DEFAULT 0,
                in_game_rarity_rank_last_week INTEGER NOT NULL DEFAULT 0,
                rank_country_last_week INTEGER NOT NULL DEFAULT 0,
                rarity_rank_country_last_week INTEGER NOT NULL DEFAULT 0,
                in_game_rarity_rank_country_last_week INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE player_queue (
                online_id TEXT NOT NULL UNIQUE,
                request_time TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                ip_address TEXT NOT NULL
            );

            CREATE TABLE log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message TEXT NOT NULL
            );

            CREATE TABLE player_cheat_finding (
                account_id INTEGER NOT NULL,
                rule_id INTEGER NOT NULL,
                np_communication_id TEXT NOT NULL,
                first_earned_date TEXT,
                second_earned_date TEXT,
                trophy_count INTEGER,
                detected_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (account_id, rule_id)
            );

            CREATE TABLE player_cheat_manual_flag (
                account_id INTEGER PRIMARY KEY,
                flagged_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                note TEXT NOT NULL DEFAULT ''
            );

            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL
            );

            CREATE TABLE trophy (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                np_communication_id TEXT NOT NULL,
                group_id TEXT NOT NULL DEFAULT 'default',
                order_id INTEGER NOT NULL,
                name TEXT NOT NULL DEFAULT '',
                UNIQUE (np_communication_id, order_id)
            );

            CREATE TABLE trophy_earned (
                trophy_id INTEGER NOT NULL,
                account_id INTEGER NOT NULL,
                earned_date TEXT,
                progress INTEGER,
                earned INTEGER NOT NULL DEFAULT 1,
                PRIMARY KEY (trophy_id, account_id)
            );

            CREATE TABLE trophy_title_player (
                np_communication_id TEXT NOT NULL,
                account_id INTEGER NOT NULL,
                PRIMARY KEY (np_communication_id, account_id)
            );

            CREATE TABLE cheat_rule (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                rule_type TEXT NOT NULL,
                mode TEXT NOT NULL DEFAULT 'review',
                is_active INTEGER NOT NULL DEFAULT 1,
                np_communication_id TEXT NOT NULL,
                label TEXT NOT NULL,
                order_id INTEGER NOT NULL,
                second_order_id INTEGER,
                earned_from TEXT,
                earned_before TEXT,
                absolute_difference INTEGER NOT NULL DEFAULT 0,
                min_seconds INTEGER,
                max_seconds INTEGER,
                min_count INTEGER,
                note TEXT NOT NULL DEFAULT '',
                created_at TEXT,
                updated_at TEXT
            );
            SQL
        );

        return $database;
    }

    /**
     * @param array<string, int|string|null> $values
     */
    public static function insertRule(PDO $database, array $values): int
    {
        $values += ['mode' => 'auto', 'is_active' => 1, 'note' => ''];
        $columns = array_keys($values);
        $statement = $database->prepare(sprintf(
            'INSERT INTO cheat_rule (%s) VALUES (%s)',
            implode(', ', $columns),
            implode(', ', array_map(static fn(string $column): string => ':' . $column, $columns))
        ));
        $statement->execute($values);

        return (int) $database->lastInsertId();
    }

    public static function addGame(PDO $database, int $id, string $npCommunicationId, string $name): void
    {
        $statement = $database->prepare('INSERT INTO trophy_title (id, np_communication_id, name) VALUES (?, ?, ?)');
        $statement->execute([$id, $npCommunicationId, $name]);
    }

    public static function addPlayer(PDO $database, int $accountId, string $onlineId, int $status = 0): void
    {
        $statement = $database->prepare('INSERT INTO player (account_id, online_id, status) VALUES (?, ?, ?)');
        $statement->execute([$accountId, $onlineId, $status]);
    }

    /**
     * Adds a trophy (or names an existing one) and returns its id.
     */
    public static function addTrophy(PDO $database, string $npCommunicationId, int $orderId, string $name = ''): int
    {
        $database
            ->prepare('INSERT OR IGNORE INTO trophy (np_communication_id, order_id) VALUES (?, ?)')
            ->execute([$npCommunicationId, $orderId]);
        $database
            ->prepare('UPDATE trophy SET name = ? WHERE np_communication_id = ? AND order_id = ?')
            ->execute([$name, $npCommunicationId, $orderId]);

        $statement = $database->prepare('SELECT id FROM trophy WHERE np_communication_id = ? AND order_id = ?');
        $statement->execute([$npCommunicationId, $orderId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array<int, ?string> $trophies order_id => earned_date
     */
    public static function addProgress(PDO $database, int $accountId, string $npCommunicationId, array $trophies, int $earned = 1): void
    {
        $database
            ->prepare('INSERT OR IGNORE INTO trophy_title_player (np_communication_id, account_id) VALUES (?, ?)')
            ->execute([$npCommunicationId, $accountId]);

        $trophy = $database->prepare(
            'INSERT OR IGNORE INTO trophy (np_communication_id, order_id) VALUES (?, ?)'
        );
        $statement = $database->prepare(
            'INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) '
            . 'SELECT id, ?, ?, ? FROM trophy WHERE np_communication_id = ? AND order_id = ?'
        );
        foreach ($trophies as $orderId => $earnedDate) {
            $trophy->execute([$npCommunicationId, $orderId]);
            $statement->execute([$accountId, $earnedDate, $earned, $npCommunicationId, $orderId]);
        }
    }
}
