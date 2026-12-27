<?php

declare(strict_types=1);

/**
 * In-memory SQLite schema shared by the IGDB tests.
 */
final class IgdbTestDatabase
{
    public static function create(): PDO
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $database->exec(
            <<<SQL
            CREATE TABLE igdb_link (
                np_communication_id TEXT PRIMARY KEY,
                igdb_game_id INTEGER NOT NULL,
                source INTEGER NOT NULL,
                linked_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                missing_at TEXT NULL
            );

            CREATE TABLE igdb_game (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                url TEXT NOT NULL,
                playstation_store_url TEXT NULL,
                first_release_date TEXT NULL,
                igdb_updated_at TEXT NOT NULL,
                fetched_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE igdb_entity (
                type INTEGER NOT NULL,
                id INTEGER NOT NULL,
                name TEXT NOT NULL,
                PRIMARY KEY (type, id)
            );

            CREATE TABLE igdb_game_entity (
                igdb_game_id INTEGER NOT NULL,
                relation INTEGER NOT NULL,
                entity_type INTEGER NOT NULL,
                entity_id INTEGER NOT NULL,
                position INTEGER NOT NULL DEFAULT 0,
                PRIMARY KEY (igdb_game_id, relation, entity_id)
            );

            CREATE TABLE igdb_release_date (
                igdb_game_id INTEGER NOT NULL,
                platform_id INTEGER NOT NULL,
                release_date TEXT NOT NULL,
                PRIMARY KEY (igdb_game_id, platform_id)
            );

            CREATE TABLE igdb_state (
                name TEXT PRIMARY KEY,
                value TEXT NOT NULL,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE igdb_submission (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                np_communication_id TEXT NOT NULL,
                kind INTEGER NOT NULL,
                igdb_reference TEXT NOT NULL DEFAULT '',
                reported_igdb_id INTEGER NULL,
                proposed_igdb_id INTEGER NULL,
                igdb_name TEXT NULL,
                igdb_url TEXT NULL,
                igdb_platforms TEXT NULL,
                lookup_status INTEGER NOT NULL DEFAULT 0,
                ip_address TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (np_communication_id, ip_address)
            );

            CREATE TABLE igdb_match_attempt (
                np_communication_id TEXT PRIMARY KEY,
                result INTEGER NOT NULL,
                matching_games INTEGER NOT NULL DEFAULT 0,
                attempted_at TEXT NOT NULL
            );

            CREATE TABLE igdb_rejection (
                np_communication_id TEXT NOT NULL,
                igdb_game_id INTEGER NOT NULL,
                rejected_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (np_communication_id, igdb_game_id)
            );

            CREATE TABLE log (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                message TEXT NOT NULL
            );
            SQL
        );

        return $database;
    }

    /**
     * The merge columns of trophy_title_meta, for tests that read IGDB data without other title tables.
     */
    public static function addMergeTable(PDO $database): void
    {
        $database->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, parent_np_communication_id TEXT NULL)');
    }

    /**
     * A games-endpoint row as IGDB returns it for IgdbGameParser::FIELDS.
     *
     * @return array<string, mixed>
     */
    public static function apiGameRow(int $id, string $name = 'Bloodborne'): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'slug' => 'bloodborne',
            'url' => 'https://www.igdb.com/games/bloodborne',
            'first_release_date' => 1427155200, // 2015-03-24
            'updated_at' => 1765000000,
            'genres' => [['id' => 12, 'name' => 'Role-playing (RPG)'], ['id' => 31, 'name' => 'Adventure']],
            'themes' => [['id' => 1, 'name' => 'Action'], ['id' => 19, 'name' => 'Horror']],
            'game_modes' => [['id' => 1, 'name' => 'Single player'], ['id' => 2, 'name' => 'Multiplayer']],
            'player_perspectives' => [['id' => 2, 'name' => 'Third person']],
            'involved_companies' => [
                ['id' => 100, 'developer' => true, 'publisher' => false, 'company' => ['id' => 1012, 'name' => 'FromSoftware']],
                ['id' => 101, 'developer' => false, 'publisher' => true, 'company' => ['id' => 10100, 'name' => 'Sony Interactive Entertainment']],
                ['id' => 102, 'developer' => true, 'publisher' => true, 'company' => ['id' => 2000, 'name' => 'Japan Studio']],
            ],
            'collections' => [['id' => 3, 'name' => 'Bloodborne']],
            'franchise' => ['id' => 7, 'name' => 'Soulsborne'],
            'franchises' => [['id' => 7, 'name' => 'Soulsborne'], ['id' => 8, 'name' => 'FromSoftware Action RPGs']],
            'release_dates' => [
                ['id' => 1, 'platform' => 48, 'date' => 1427241600], // PS4 2015-03-25
                ['id' => 2, 'platform' => 48, 'date' => 1427155200], // PS4 2015-03-24 (earliest wins)
                ['id' => 3, 'platform' => 167, 'date' => 1605139200], // PS5 2020-11-12
                ['id' => 4, 'platform' => 6], // no date: ignored
            ],
            'websites' => [
                ['id' => 51, 'type' => 1, 'url' => 'https://www.bloodborne.com'],
                ['id' => 52, 'type' => 23, 'url' => 'https://store.playstation.com/en-us/concept/10000253?smcid=igdb'],
            ],
            'external_games' => [
                ['id' => 61, 'external_game_source' => 36, 'url' => 'https://store.playstation.com/en-us/product/other'],
            ],
            'age_ratings' => [
                ['id' => 71, 'rating_category' => ['id' => 4, 'rating' => 'Sixteen', 'organization' => ['id' => 2, 'name' => 'PEGI']]],
                ['id' => 72, 'rating_category' => ['id' => 11, 'rating' => 'M', 'organization' => ['id' => 1, 'name' => 'ESRB']]],
                ['id' => 73, 'rating_category' => 5], // not expanded: ignored
            ],
            'language_supports' => [
                ['id' => 81, 'language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => ['id' => 1, 'name' => 'Audio']],
                ['id' => 82, 'language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => ['id' => 2, 'name' => 'Subtitles']],
                ['id' => 83, 'language' => ['id' => 12, 'name' => 'Japanese'], 'language_support_type' => ['id' => 2, 'name' => 'Subtitles']],
                ['id' => 84, 'language' => ['id' => 7, 'name' => 'English'], 'language_support_type' => ['id' => 3, 'name' => 'Interface']],
            ],
        ];
    }
}
