<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use Closure;
use JsonException;
use PDO;
use PSN100\GameAvailabilityStatus;

/**
 * Values offered by the IGDB filter form on /game. Only values that at least one listed
 * trophy list has are offered: listed values by name (age ratings by organization and age),
 * search results most common first.
 *
 * Counting the listed values reads every IGDB link, which is too slow for every visit to
 * /game, so the IGDB cron job stores them in igdb_state (refreshListedOptions()). Missing
 * or stale stored values are counted live.
 */
final readonly class IgdbFilterOptionRepository
{
    public const int MAX_SEARCH_RESULTS = 20;

    public const int MIN_SEARCH_LENGTH = 2;

    public const int MAX_SEARCH_LENGTH = 100;

    private const int MAX_LISTED_OPTIONS = 100;

    /** The cron job refreshes the stored values every 10 minutes; older ones are counted live. */
    public const int LISTED_OPTIONS_MAX_AGE_SECONDS = 3600;

    private const string STATE_KEY_PREFIX = 'filter_options:';

    private IgdbStateRepository $state;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param (Closure(): int)|null $clock current Unix time
     */
    public function __construct(
        private PDO $database,
        ?IgdbStateRepository $state = null,
        ?Closure $clock = null,
    ) {
        $this->state = $state ?? new IgdbStateRepository($database);
        $this->clock = $clock ?? time(...);
    }

    /**
     * Every value of a relation, for relations with a short value list (genres, themes and so on).
     *
     * @return list<IgdbFilterOption>
     */
    #[\NoDiscard]
    public function findAll(IgdbRelation $relation): array
    {
        return $this->readListedOptions($relation) ?? $this->countListedOptions($relation);
    }

    /**
     * Counts the values of every relation with a short value list and stores them for findAll().
     *
     * @return int relations stored
     */
    public function refreshListedOptions(): int
    {
        $stored = 0;
        foreach (IgdbRelation::cases() as $relation) {
            if (!$relation->hasShortValueList()) {
                continue;
            }

            $this->state->set(self::stateKey($relation), json_encode([
                'refreshed_at' => ($this->clock)(),
                'options' => $this->countListedOptions($relation),
            ], JSON_THROW_ON_ERROR));
            $stored++;
        }

        return $stored;
    }

    /**
     * @return list<IgdbFilterOption>
     */
    private function countListedOptions(IgdbRelation $relation): array
    {
        $options = $this->fetch($relation, '', [], [], self::MAX_LISTED_OPTIONS);
        usort($options, $relation === IgdbRelation::AgeRating
            // "PEGI 3", "PEGI 7", "PEGI 12": IGDB numbers the ratings of each organization from youngest up.
            ? static fn(IgdbFilterOption $a, IgdbFilterOption $b): int => [self::organization($a->name), $a->id]
                <=> [self::organization($b->name), $b->id]
            : static fn(IgdbFilterOption $a, IgdbFilterOption $b): int => [strtolower($a->name), $a->id]
                <=> [strtolower($b->name), $b->id]);

        return $options;
    }

    /**
     * @return list<IgdbFilterOption>|null null when nothing usable is stored
     */
    private function readListedOptions(IgdbRelation $relation): ?array
    {
        $json = $this->state->get(self::stateKey($relation));
        if ($json === null) {
            return null;
        }

        try {
            $data = json_decode($json, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $refreshedAt = is_array($data) ? ($data['refreshed_at'] ?? null) : null;
        $rows = is_array($data) ? ($data['options'] ?? null) : null;
        if (
            !is_int($refreshedAt)
            || ($this->clock)() - $refreshedAt > self::LISTED_OPTIONS_MAX_AGE_SECONDS
            || !is_array($rows)
            || !array_is_list($rows)
        ) {
            return null;
        }

        $options = [];
        foreach ($rows as $row) {
            if (
                !is_array($row)
                || !is_int($row['id'] ?? null)
                || !is_string($row['name'] ?? null)
                || !is_int($row['count'] ?? null)
            ) {
                return null;
            }

            $options[] = new IgdbFilterOption($row['id'], $row['name'], $row['count']);
        }

        return $options;
    }

    private static function organization(string $ageRating): string
    {
        return strtolower(explode(' ', $ageRating, 2)[0]);
    }

    private static function stateKey(IgdbRelation $relation): string
    {
        return self::STATE_KEY_PREFIX . $relation->queryKey();
    }

    /**
     * Values whose name contains the search term.
     *
     * @return list<IgdbFilterOption>
     */
    #[\NoDiscard]
    public function search(IgdbRelation $relation, string $term): array
    {
        $term = trim($term);
        $length = mb_strlen($term);
        if ($length < self::MIN_SEARCH_LENGTH || $length > self::MAX_SEARCH_LENGTH) {
            throw new \InvalidArgumentException(sprintf(
                'The search term must be %d to %d characters.',
                self::MIN_SEARCH_LENGTH,
                self::MAX_SEARCH_LENGTH
            ));
        }

        $pattern = '%' . strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';

        return $this->fetch(
            $relation,
            " AND e.name LIKE :term ESCAPE '!'",
            [':term' => $pattern],
            [],
            self::MAX_SEARCH_RESULTS
        );
    }

    /**
     * The given values in the given order, also when no listed trophy list has them any more.
     *
     * @param list<int> $ids
     * @return list<IgdbFilterOption>
     */
    #[\NoDiscard]
    public function findByIds(IgdbRelation $relation, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        $idParameters = [];
        foreach (array_values($ids) as $index => $id) {
            $placeholders[] = ':id_' . $index;
            $idParameters[':id_' . $index] = $id;
        }

        $found = [];
        $sql = ' AND e.id IN (' . implode(', ', $placeholders) . ')';
        foreach ($this->fetch($relation, $sql, [], $idParameters, count($ids)) as $option) {
            $found[$option->id] = $option;
        }

        $missing = array_values(array_filter($ids, static fn(int $id): bool => !isset($found[$id])));
        if ($missing !== []) {
            $statement = $this->database->prepare(sprintf(
                'SELECT id, name FROM igdb_entity WHERE type = ? AND id IN (%s)',
                implode(', ', array_fill(0, count($missing), '?'))
            ));
            $statement->bindValue(1, $relation->entityType()->value, PDO::PARAM_INT);
            foreach ($missing as $index => $id) {
                $statement->bindValue($index + 2, $id, PDO::PARAM_INT);
            }
            $statement->execute();
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $found[(int) $row['id']] = new IgdbFilterOption((int) $row['id'], (string) $row['name'], 0);
            }
        }

        return array_map(
            static fn(int $id): IgdbFilterOption => $found[$id] ?? new IgdbFilterOption($id, '#' . $id, 0),
            array_values($ids)
        );
    }

    /**
     * @param array<string, string> $stringParameters
     * @param array<string, int> $intParameters
     * @return list<IgdbFilterOption>
     */
    private function fetch(
        IgdbRelation $relation,
        string $extraCondition,
        array $stringParameters,
        array $intParameters,
        int $limit
    ): array {
        $statement = $this->database->prepare(sprintf(
            <<<'SQL'
            SELECT
                e.id,
                e.name,
                COUNT(DISTINCT il.np_communication_id) AS title_count
            FROM
                igdb_game_entity ige
                JOIN igdb_entity e ON e.type = ige.entity_type AND e.id = ige.entity_id
                JOIN igdb_link il ON il.igdb_game_id = ige.igdb_game_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = il.np_communication_id
            WHERE
                ige.relation = :relation
                AND ttm.status != :merged_status%s
            GROUP BY
                e.id,
                e.name
            ORDER BY
                title_count DESC,
                e.name,
                e.id
            LIMIT %d
            SQL,
            $extraCondition,
            max(1, $limit)
        ));
        $statement->bindValue(':relation', $relation->value, PDO::PARAM_INT);
        $statement->bindValue(':merged_status', GameAvailabilityStatus::MERGED->value, PDO::PARAM_INT);
        foreach ($stringParameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_STR);
        }
        foreach ($intParameters as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map(
            static fn(array $row): IgdbFilterOption => new IgdbFilterOption(
                (int) $row['id'],
                (string) $row['name'],
                (int) $row['title_count']
            ),
            $rows
        );
    }
}
