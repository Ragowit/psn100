<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * IGDB filters for the game list, read from query parameters such as
 * "genre=5,31" (games with both genres) and "exact=genre" (games with exactly
 * those genres, nothing less or more). The list form ("genre[]=5&genre[]=31"),
 * which the filter form on /game sends, is read the same way.
 */
final readonly class IgdbGameListFilter
{
    public const string EXACT_PARAMETER = 'exact';

    private const int MAX_IDS_PER_RELATION = 20;

    /**
     * @param array<int, list<int>> $idsByRelation relation value => entity ids, in IgdbRelation order
     * @param array<int, true> $exactRelations relation value => true
     */
    private function __construct(
        private array $idsByRelation,
        private array $exactRelations,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromArray(array $queryParameters): self
    {
        $exactKeys = self::parseList($queryParameters[self::EXACT_PARAMETER] ?? null);

        $idsByRelation = [];
        $exactRelations = [];
        foreach (IgdbRelation::cases() as $relation) {
            $ids = [];
            foreach (self::parseList($queryParameters[$relation->queryKey()] ?? null) as $part) {
                if (preg_match('/^[1-9][0-9]{0,9}$/', $part) === 1 && (int) $part <= 4294967295) {
                    $ids[(int) $part] = true;
                }
            }

            if ($ids === []) {
                continue;
            }

            $idsByRelation[$relation->value] = array_slice(array_keys($ids), 0, self::MAX_IDS_PER_RELATION);
            if (in_array($relation->queryKey(), $exactKeys, true)) {
                $exactRelations[$relation->value] = true;
            }
        }

        return new self($idsByRelation, $exactRelations);
    }

    /**
     * Query parameters for a link that filters on these values.
     *
     * @param list<int> $ids
     * @return array<string, string>
     */
    #[\NoDiscard]
    public static function queryFor(IgdbRelation $relation, array $ids, bool $exact = false): array
    {
        $parameters = [$relation->queryKey() => implode(',', $ids)];
        if ($exact) {
            $parameters[self::EXACT_PARAMETER] = $relation->queryKey();
        }

        return $parameters;
    }

    /**
     * Every query parameter name this filter reads.
     *
     * @return list<string>
     */
    #[\NoDiscard]
    public static function parameterNames(): array
    {
        return [
            ...array_map(static fn(IgdbRelation $relation): string => $relation->queryKey(), IgdbRelation::cases()),
            self::EXACT_PARAMETER,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->idsByRelation === [];
    }

    /**
     * @return array<int, list<int>> relation value => entity ids
     */
    public function getIdsByRelation(): array
    {
        return $this->idsByRelation;
    }

    public function isExact(IgdbRelation $relation): bool
    {
        return isset($this->exactRelations[$relation->value]);
    }

    /**
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function toQueryParameters(): array
    {
        $parameters = [];
        $exactKeys = [];
        foreach ($this->idsByRelation as $relationValue => $ids) {
            $relation = IgdbRelation::from($relationValue);
            $parameters[$relation->queryKey()] = implode(',', $ids);
            if ($this->isExact($relation)) {
                $exactKeys[] = $relation->queryKey();
            }
        }

        if ($exactKeys !== []) {
            $parameters[self::EXACT_PARAMETER] = implode(',', $exactKeys);
        }

        return $parameters;
    }

    /**
     * @return list<string>
     */
    private static function parseList(mixed $value): array
    {
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                if (is_string($item) || is_int($item)) {
                    array_push($parts, ...self::parseList($item));
                }
            }

            return $parts;
        }

        if (!is_string($value) && !is_int($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(trim(...), explode(',', (string) $value)),
            static fn(string $part): bool => $part !== ''
        ));
    }
}
