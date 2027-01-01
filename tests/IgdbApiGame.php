<?php

declare(strict_types=1);

/**
 * What IGDB answers with about a game.
 */
final class IgdbApiGame
{
    /**
     * A games-endpoint row as IGDB returns it for IgdbGameParser::FIELDS.
     *
     * @return array<string, mixed>
     */
    public static function row(int $id, string $name = 'Bloodborne'): array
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
