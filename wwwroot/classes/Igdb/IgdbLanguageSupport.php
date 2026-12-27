<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Reads the supported languages of a game from an IGDB games row (queried with FIELDS). Each
 * language_supports row names a language and a support type ("Audio", "Subtitles" or
 * "Interface"); the type picks the relation and the language is stored as an igdb_entity.
 */
final readonly class IgdbLanguageSupport
{
    public const string FIELDS = 'language_supports.language.name,language_supports.language_support_type.name';

    private const int MAX_LENGTH = 255;

    /**
     * @param array<string, mixed> $row
     * @return list<IgdbGameRelation>
     */
    #[\NoDiscard]
    public static function relations(array $row): array
    {
        $supports = $row['language_supports'] ?? null;
        if (!is_array($supports)) {
            return [];
        }

        $result = [];
        foreach ($supports as $support) {
            if (!is_array($support) || !is_array($support['language'] ?? null)) {
                continue;
            }

            $relation = self::relationForType($support['language_support_type'] ?? null);
            $id = $support['language']['id'] ?? null;
            $name = $support['language']['name'] ?? null;
            if ($relation === null || !is_int($id) || $id <= 0 || !is_string($name) || trim($name) === '') {
                continue;
            }

            $result[] = new IgdbGameRelation($relation, $id, mb_substr(trim($name), 0, self::MAX_LENGTH));
        }

        return $result;
    }

    private static function relationForType(mixed $type): ?IgdbRelation
    {
        $name = is_array($type) ? ($type['name'] ?? null) : null;
        if (!is_string($name)) {
            return null;
        }

        return match (strtolower(trim($name))) {
            'audio' => IgdbRelation::AudioLanguage,
            'subtitles' => IgdbRelation::SubtitleLanguage,
            'interface' => IgdbRelation::InterfaceLanguage,
            default => null,
        };
    }
}
