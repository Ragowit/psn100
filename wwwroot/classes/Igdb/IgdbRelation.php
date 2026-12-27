<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * How an IGDB game relates to an igdb_entity row (igdb_game_entity.relation).
 */
enum IgdbRelation: int
{
    case Genre = 1;
    case Theme = 2;
    case GameMode = 3;
    case PlayerPerspective = 4;
    case Developer = 5;
    case Publisher = 6;
    case Series = 7;
    case Franchise = 8;
    case AgeRating = 9;
    case AudioLanguage = 10;
    case SubtitleLanguage = 11;
    case InterfaceLanguage = 12;

    #[\NoDiscard]
    public function entityType(): IgdbEntityType
    {
        return match ($this) {
            self::Genre => IgdbEntityType::Genre,
            self::Theme => IgdbEntityType::Theme,
            self::GameMode => IgdbEntityType::GameMode,
            self::PlayerPerspective => IgdbEntityType::PlayerPerspective,
            self::Developer, self::Publisher => IgdbEntityType::Company,
            self::Series => IgdbEntityType::Collection,
            self::Franchise => IgdbEntityType::Franchise,
            self::AgeRating => IgdbEntityType::AgeRatingCategory,
            self::AudioLanguage, self::SubtitleLanguage, self::InterfaceLanguage => IgdbEntityType::Language,
        };
    }

    /**
     * Order and labels used on the game page.
     *
     * @return array<int, string> relation value => label
     */
    #[\NoDiscard]
    public static function displayLabels(): array
    {
        return [
            self::Genre->value => 'Genres',
            self::Developer->value => 'Developers',
            self::Publisher->value => 'Publishers',
            self::GameMode->value => 'Game modes',
            self::Theme->value => 'Themes',
            self::PlayerPerspective->value => 'Player perspectives',
            self::Series->value => 'Series',
            self::Franchise->value => 'Franchises',
            self::AgeRating->value => 'Age ratings',
            self::AudioLanguage->value => 'Audio languages',
            self::SubtitleLanguage->value => 'Subtitle languages',
            self::InterfaceLanguage->value => 'Interface languages',
        ];
    }

    /**
     * Query parameter that filters the game list on this relation, e.g. "genre".
     */
    #[\NoDiscard]
    public function queryKey(): string
    {
        return match ($this) {
            self::Genre => 'genre',
            self::Theme => 'theme',
            self::GameMode => 'mode',
            self::PlayerPerspective => 'perspective',
            self::Developer => 'developer',
            self::Publisher => 'publisher',
            self::Series => 'series',
            self::Franchise => 'franchise',
            self::AgeRating => 'age_rating',
            self::AudioLanguage => 'audio',
            self::SubtitleLanguage => 'subtitles',
            self::InterfaceLanguage => 'interface',
        };
    }

    #[\NoDiscard]
    public static function tryFromQueryKey(string $key): ?self
    {
        foreach (self::cases() as $relation) {
            if ($relation->queryKey() === $key) {
                return $relation;
            }
        }

        return null;
    }

    #[\NoDiscard]
    public function displayLabel(): string
    {
        return self::displayLabels()[$this->value];
    }

    /**
     * Whether IGDB keeps a short, fixed list of values for this relation (a hundred at most),
     * so every value can be listed in the filter form. Companies, series and franchises are
     * searched instead.
     */
    #[\NoDiscard]
    public function hasShortValueList(): bool
    {
        return match ($this) {
            self::Genre, self::Theme, self::GameMode, self::PlayerPerspective, self::AgeRating,
            self::AudioLanguage, self::SubtitleLanguage, self::InterfaceLanguage => true,
            self::Developer, self::Publisher, self::Series, self::Franchise => false,
        };
    }
}
