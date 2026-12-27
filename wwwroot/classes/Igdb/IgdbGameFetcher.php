<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;

/**
 * Builds the IGDB queries used by the sync. IGDB returns at most 500 rows per
 * request, so ids are sent in chunks of 500.
 */
final readonly class IgdbGameFetcher
{
    private const int PAGE_SIZE = 500;

    public function __construct(
        private IgdbClient $client,
        private IgdbGameParser $parser = new IgdbGameParser(),
    ) {
    }

    /**
     * @param list<int> $ids
     * @return array<int, IgdbGame> keyed by IGDB id; ids IGDB doesn't know are left out
     */
    public function fetchGames(array $ids): array
    {
        $games = [];
        foreach (array_chunk($this->normalizeIds($ids), self::PAGE_SIZE) as $chunk) {
            $rows = $this->client->query('games', sprintf(
                'fields %s; where id = (%s); limit %d;',
                IgdbGameParser::FIELDS,
                implode(',', $chunk),
                self::PAGE_SIZE
            ));

            foreach ($rows as $row) {
                try {
                    $game = $this->parser->parse($row);
                } catch (IgdbApiException) {
                    // A row without id or name can never be stored. Leaving it out marks the game
                    // as missing (and logs it) instead of failing the whole run again and again.
                    continue;
                }

                $games[$game->id] = $game;
            }
        }

        return $this->datesBundlesByContent($games);
    }

    /**
     * A bundle ("Diablo III: Eternal Collection") gets the earliest first release of the games it
     * contains when that is earlier than its own, so it sorts by when its games first came out.
     * A contained remaster, port or DLC counts with its original's date (version_parent /
     * parent_game), since IGDB often lists only those in a bundle and not the original itself.
     *
     * @param array<int, IgdbGame> $games
     * @return array<int, IgdbGame>
     */
    private function datesBundlesByContent(array $games): array
    {
        $bundleIds = array_keys(array_filter($games, static fn(IgdbGame $game): bool => $game->isBundle));
        if ($bundleIds === []) {
            return $games;
        }

        foreach ($this->earliestContentReleaseDates($bundleIds) as $bundleId => $date) {
            $game = $games[$bundleId];
            if ($game->firstReleaseDate === null || $date < $game->firstReleaseDate) {
                $games[$bundleId] = $game->withFirstReleaseDate($date);
            }
        }

        return $games;
    }

    /**
     * @param list<int> $bundleIds
     * @return array<int, DateTimeImmutable> bundle id => earliest first release among its games
     *     and their originals
     */
    private function earliestContentReleaseDates(array $bundleIds): array
    {
        $wanted = array_fill_keys($bundleIds, true);
        $earliest = [];

        foreach (array_chunk($this->normalizeIds($bundleIds), self::PAGE_SIZE) as $chunk) {
            $offset = 0;
            while (true) {
                $rows = $this->client->query('games', sprintf(
                    'fields bundles,first_release_date,version_parent.first_release_date,'
                        . 'parent_game.first_release_date; where bundles = (%s); sort id asc; limit %d; offset %d;',
                    implode(',', $chunk),
                    self::PAGE_SIZE,
                    $offset
                ));

                foreach ($rows as $row) {
                    $timestamp = $this->earliestOwnOrOriginalDate($row);
                    $bundles = $row['bundles'] ?? null;
                    if ($timestamp === null || !is_array($bundles)) {
                        continue;
                    }

                    foreach ($bundles as $bundleId) {
                        if (is_int($bundleId) && isset($wanted[$bundleId])) {
                            $earliest[$bundleId] = min($earliest[$bundleId] ?? $timestamp, $timestamp);
                        }
                    }
                }

                if (count($rows) < self::PAGE_SIZE) {
                    break;
                }

                $offset += self::PAGE_SIZE;
            }
        }

        return array_map(
            static fn(int $timestamp): DateTimeImmutable => new DateTimeImmutable('@' . $timestamp),
            $earliest
        );
    }

    /**
     * @param array<mixed> $row
     */
    private function earliestOwnOrOriginalDate(array $row): ?int
    {
        $dates = [$row['first_release_date'] ?? null];
        foreach (['version_parent', 'parent_game'] as $field) {
            $original = $row[$field] ?? null;
            $dates[] = is_array($original) ? ($original['first_release_date'] ?? null) : null;
        }

        $dates = array_filter($dates, is_int(...));

        return $dates === [] ? null : min($dates);
    }

    /**
     * Games among $ids where the game itself, one of its release dates, involved
     * companies, store entries (external_games) or language supports changed after
     * $since. Websites
     * and age ratings have no updated_at, so their changes arrive with the weekly
     * full refresh.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function findChangedGameIds(array $ids, DateTimeImmutable $since): array
    {
        $changed = [];
        $timestamp = $since->getTimestamp();

        foreach (array_chunk($this->normalizeIds($ids), self::PAGE_SIZE) as $chunk) {
            $idList = implode(',', $chunk);

            $queries = [
                ['games', 'id'],
                ['release_dates', 'game'],
                ['involved_companies', 'game'],
                ['external_games', 'game'],
                ['language_supports', 'game'],
            ];

            foreach ($queries as [$endpoint, $field]) {
                $where = sprintf('%s = (%s) & updated_at > %d', $field, $idList, $timestamp);
                foreach ($this->queryAllPages($endpoint, $field, $where) as $id) {
                    $changed[$id] = true;
                }
            }
        }

        $result = array_keys($changed);
        sort($result);

        return $result;
    }

    /**
     * @return list<int>
     */
    private function queryAllPages(string $endpoint, string $field, string $where): array
    {
        $values = [];
        $offset = 0;

        while (true) {
            $rows = $this->client->query($endpoint, sprintf(
                'fields %s; where %s; sort id asc; limit %d; offset %d;',
                $field,
                $where,
                self::PAGE_SIZE,
                $offset
            ));

            foreach ($rows as $row) {
                $value = $row[$field] ?? null;
                if (is_int($value) && $value > 0) {
                    $values[] = $value;
                }
            }

            if (count($rows) < self::PAGE_SIZE) {
                return $values;
            }

            $offset += self::PAGE_SIZE;
        }
    }

    /**
     * @param list<int> $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $filtered = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
        sort($filtered);

        return $filtered;
    }
}
