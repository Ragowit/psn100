<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Reads the age ratings of a game from an IGDB games row (queried with FIELDS). Each rating
 * points to an age_rating_categories row, which is stored as an igdb_entity named after its
 * organization and rating, e.g. "PEGI 18" or "ESRB M".
 */
final readonly class IgdbAgeRating
{
    public const string FIELDS = 'age_ratings.rating_category.rating,age_ratings.rating_category.organization.name';

    private const int MAX_LENGTH = 255;

    /** Ratings IGDB spells as words, e.g. "Eighteen" or "CLASS_IND_Twelve". */
    private const array NUMBER_WORDS = [
        'three' => '3',
        'six' => '6',
        'seven' => '7',
        'ten' => '10',
        'twelve' => '12',
        'fourteen' => '14',
        'fifteen' => '15',
        'sixteen' => '16',
        'eighteen' => '18',
    ];

    /**
     * @param array<string, mixed> $row
     * @return list<IgdbGameRelation>
     */
    #[\NoDiscard]
    public static function relations(array $row): array
    {
        $ratings = $row['age_ratings'] ?? null;
        if (!is_array($ratings)) {
            return [];
        }

        $result = [];
        foreach ($ratings as $rating) {
            $category = is_array($rating) ? ($rating['rating_category'] ?? null) : null;
            if (!is_array($category)) {
                continue;
            }

            $id = $category['id'] ?? null;
            $name = self::displayName($category);
            if (!is_int($id) || $id <= 0 || $name === null) {
                continue;
            }

            $result[] = new IgdbGameRelation(IgdbRelation::AgeRating, $id, $name);
        }

        return $result;
    }

    /**
     * "PEGI" + "16" => "PEGI 16", "ESRB" + "E10+" => "ESRB E10+". IGDB used to spell ratings as
     * words with the organization in front ("Eighteen", "CERO_A"); those become "PEGI 18" and "CERO A".
     *
     * @param array<mixed> $category an age_rating_categories row with organization.name
     */
    #[\NoDiscard]
    public static function displayName(array $category): ?string
    {
        $rating = $category['rating'] ?? null;
        if (!is_string($rating) || trim($rating) === '') {
            return null;
        }

        $organization = $category['organization'] ?? null;
        $organization = is_array($organization) ? ($organization['name'] ?? null) : null;
        $organization = is_string($organization) ? trim($organization) : '';

        $words = preg_split('/[\s_]+/', trim($rating), -1, PREG_SPLIT_NO_EMPTY);
        if ($words === false) {
            return null;
        }

        $organizationWords = preg_split('/[\s_]+/', $organization, -1, PREG_SPLIT_NO_EMPTY);
        $organizationWords = $organizationWords === false ? [] : $organizationWords;
        $prefixLength = count($organizationWords);
        $hasPrefix = $prefixLength > 0
            && count($words) > $prefixLength
            && array_map(strtolower(...), array_slice($words, 0, $prefixLength))
                === array_map(strtolower(...), $organizationWords);
        if ($hasPrefix) {
            $words = array_slice($words, $prefixLength);
        }

        $words = array_map(
            static fn(string $word): string => self::NUMBER_WORDS[strtolower($word)] ?? $word,
            $words
        );

        $name = trim($organization . ' ' . implode(' ', $words));

        return mb_substr($name, 0, self::MAX_LENGTH);
    }
}
