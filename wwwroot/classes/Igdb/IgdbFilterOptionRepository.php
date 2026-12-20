<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use PDO;
use PSN100\GameAvailabilityStatus;

/**
 * Values offered by the IGDB filter form on /game. Only values that at least one listed
 * trophy list has are offered: listed values by name, search results most common first.
 */
final readonly class IgdbFilterOptionRepository
{
    public const int MAX_SEARCH_RESULTS = 20;

    public const int MIN_SEARCH_LENGTH = 2;

    public const int MAX_SEARCH_LENGTH = 100;

    private const int MAX_LISTED_OPTIONS = 100;

    public function __construct(private PDO $database)
    {
    }

    /**
     * Every value of a relation, for relations with a short value list (genres, themes and so on).
     *
     * @return list<IgdbFilterOption>
     */
    #[\NoDiscard]
    public function findAll(IgdbRelation $relation): array
    {
        $options = $this->fetch($relation, '', [], [], self::MAX_LISTED_OPTIONS);
        usort(
            $options,
            static fn(IgdbFilterOption $a, IgdbFilterOption $b): int => [strtolower($a->name), $a->id]
                <=> [strtolower($b->name), $b->id]
        );

        return $options;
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

        return array_map(
            static fn(array $row): IgdbFilterOption => new IgdbFilterOption(
                (int) $row['id'],
                (string) $row['name'],
                (int) $row['title_count']
            ),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }
}
