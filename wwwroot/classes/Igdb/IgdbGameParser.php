<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns a row from IGDB's games endpoint (queried with FIELDS) into an IgdbGame.
 */
final readonly class IgdbGameParser
{
    public const string FIELDS = 'name,slug,url,first_release_date,updated_at,game_type.type,'
        . 'version_parent.first_release_date,parent_game.first_release_date,'
        . 'genres.name,themes.name,game_modes.name,player_perspectives.name,'
        . 'involved_companies.developer,involved_companies.publisher,involved_companies.company.name,'
        . 'collections.name,franchise.name,franchises.name,'
        . 'release_dates.date,release_dates.platform,'
        . IgdbStoreLink::FIELDS . ','
        . IgdbAgeRating::FIELDS . ','
        . IgdbLanguageSupport::FIELDS;

    private const string URL_PREFIX = 'https://www.igdb.com/games/';

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public function parse(array $row): IgdbGame
    {
        $id = $row['id'] ?? null;
        $name = $row['name'] ?? null;
        if (!is_int($id) || $id <= 0 || !is_string($name) || trim($name) === '') {
            throw new IgdbApiException('IGDB game row is missing id or name.');
        }

        $relations = [
            ...$this->parseNamed($row['genres'] ?? null, IgdbRelation::Genre),
            ...$this->parseNamed($row['themes'] ?? null, IgdbRelation::Theme),
            ...$this->parseNamed($row['game_modes'] ?? null, IgdbRelation::GameMode),
            ...$this->parseNamed($row['player_perspectives'] ?? null, IgdbRelation::PlayerPerspective),
            ...$this->parseCompanies($row['involved_companies'] ?? null),
            ...$this->parseNamed($row['collections'] ?? null, IgdbRelation::Series),
            ...$this->parseNamed(
                [$row['franchise'] ?? null, ...(is_array($row['franchises'] ?? null) ? $row['franchises'] : [])],
                IgdbRelation::Franchise
            ),
            ...IgdbAgeRating::relations($row),
            ...IgdbLanguageSupport::relations($row),
        ];

        return new IgdbGame(
            $id,
            $this->truncate(trim($name)),
            $this->buildUrl($row),
            $this->parseFirstReleaseDate($row),
            $this->parseDate($row['updated_at'] ?? null) ?? new DateTimeImmutable('@0'),
            $this->unique($relations),
            $this->parseReleaseDates($row['release_dates'] ?? null),
            IgdbStoreLink::playStationStoreUrl($row),
            $this->gameTypeIs($row['game_type'] ?? null, 'bundle'),
        );
    }

    /**
     * @return list<IgdbGameRelation>
     */
    private function parseNamed(mixed $items, IgdbRelation $relation): array
    {
        if (!is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $entityId = $item['id'] ?? null;
            $entityName = $item['name'] ?? null;
            if (!is_int($entityId) || $entityId <= 0 || !is_string($entityName) || trim($entityName) === '') {
                continue;
            }

            $result[] = new IgdbGameRelation($relation, $entityId, $this->truncate(trim($entityName)));
        }

        return $result;
    }

    /**
     * @return list<IgdbGameRelation>
     */
    private function parseCompanies(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_array($item['company'] ?? null)) {
                continue;
            }

            if (($item['developer'] ?? false) === true) {
                $result = [...$result, ...$this->parseNamed([$item['company']], IgdbRelation::Developer)];
            }

            if (($item['publisher'] ?? false) === true) {
                $result = [...$result, ...$this->parseNamed([$item['company']], IgdbRelation::Publisher)];
            }
        }

        return $result;
    }

    /**
     * @return array<int, DateTimeImmutable>
     */
    private function parseReleaseDates(mixed $items): array
    {
        if (!is_array($items)) {
            return [];
        }

        $result = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_int($item['platform'] ?? null)) {
                continue;
            }

            $date = $this->parseDate($item['date'] ?? null);
            if ($date === null) {
                continue;
            }

            $platform = $item['platform'];
            if (!isset($result[$platform]) || $date < $result[$platform]) {
                $result[$platform] = $date;
            }
        }

        ksort($result);

        return $result;
    }

    /**
     * A remaster or port (Assassin's Creed Brotherhood on PS4, 2016) first came out as its original
     * (2010), so it gets the original's date when that is earlier. Its own date still shows as the
     * platform date. A remake is a different game and keeps its own date.
     *
     * @param array<string, mixed> $row
     */
    private function parseFirstReleaseDate(array $row): ?DateTimeImmutable
    {
        $dates = [$this->parseDate($row['first_release_date'] ?? null)];
        $gameType = $row['game_type'] ?? null;
        if ($this->gameTypeIs($gameType, 'remaster') || $this->gameTypeIs($gameType, 'port')) {
            foreach (['version_parent', 'parent_game'] as $field) {
                $original = $row[$field] ?? null;
                $dates[] = is_array($original) ? $this->parseDate($original['first_release_date'] ?? null) : null;
            }
        }

        $dates = array_filter($dates, static fn(?DateTimeImmutable $date): bool => $date !== null);

        return $dates === [] ? null : min($dates);
    }

    private function gameTypeIs(mixed $gameType, string $expected): bool
    {
        $type = is_array($gameType) ? ($gameType['type'] ?? null) : null;

        return is_string($type) && strtolower(trim($type)) === $expected;
    }

    private function parseDate(mixed $timestamp): ?DateTimeImmutable
    {
        if (!is_int($timestamp)) {
            return null;
        }

        return new DateTimeImmutable('@' . $timestamp)->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildUrl(array $row): string
    {
        $url = $row['url'] ?? null;
        if (is_string($url) && str_starts_with($url, self::URL_PREFIX) && mb_strlen($url) <= 255) {
            return $url;
        }

        $slug = $row['slug'] ?? null;
        if (is_string($slug) && preg_match('/^[a-z0-9-]{1,200}$/', $slug) === 1) {
            return self::URL_PREFIX . $slug;
        }

        return '';
    }

    /**
     * @param list<IgdbGameRelation> $relations
     * @return list<IgdbGameRelation>
     */
    private function unique(array $relations): array
    {
        $seen = [];
        $result = [];
        foreach ($relations as $relation) {
            $key = $relation->relation->value . ':' . $relation->entityId;
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $result[] = $relation;
        }

        return $result;
    }

    private function truncate(string $value): string
    {
        return mb_substr($value, 0, 255);
    }
}
