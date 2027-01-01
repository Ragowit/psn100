<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * How to find out which trophies in two versions of a game are the same.
 */
enum MergeMethod: string
{
    case Order = 'order';
    case Name = 'name';
    case Icon = 'icon';

    /**
     * @param array<int, array<string, int|string|null>> $child rows from StoredTitle by order id
     * @param array<int, array<string, int|string|null>> $parent
     * @return array<int, int> the parent's order ids by the child's
     */
    public function pair(array $child, array $parent): array
    {
        $pairs = TrophyMatcher::pair($child, $parent, match ($this) {
            self::Order => TrophyKey::place(...),
            self::Name => TrophyKey::name(...),
            self::Icon => TrophyKey::icon(...),
        });

        if ($this === self::Name) {
            $pairs += TrophyMatcher::pairRest($child, $parent, $pairs, TrophyKey::nameAndDetail(...));
            ksort($pairs);
        }

        return $pairs;
    }

    /**
     * Connects the trophies that the method recognizes. Those that are connected already stay so, except for doubtful
     * pairs that are in the way of what the method recognizes.
     *
     * @param array<int, array<string, int|string|null>> $child rows from StoredTitle by order id
     * @param array<int, array<string, int|string|null>> $parent
     * @param array<int, int> $connections the parent's order ids by the child's, before the merge
     * @return array<int, int> the same after it
     */
    public function connect(array $child, array $parent, array $connections): array
    {
        $pairs = $this->pair($child, $parent);

        foreach (TrophyMatcher::findDoubtfulPairs($child, $parent, $connections) as $doubtful) {
            if (isset($pairs[$doubtful->childOrderId]) || in_array($doubtful->parentOrderId, $pairs, true)) {
                unset($connections[$doubtful->childOrderId]);
            }
        }

        $connections += array_diff($pairs, $connections);
        ksort($connections);

        return $connections;
    }

    /**
     * Finds the method that connects the version to most of the trophies that it isn't connected to yet, and only
     * with trophies that have the same name, text or picture. It may not make a doubtful connection, or change one,
     * except when two of the version's trophies are connected to the same one.
     *
     * @param array<int, array<string, int|string|null>> $child rows from StoredTitle by order id
     * @param array<int, array<string, int|string|null>> $parent
     * @param array<int, int> $connections the parent's order ids by the child's
     * @return self|null null when a person has to compare the trophies
     */
    public static function findCertain(array $child, array $parent, array $connections): ?self
    {
        $certain = null;
        $mostAdded = 0;

        foreach (self::cases() as $method) {
            $result = $method->connect($child, $parent, $connections);
            $added = array_diff_assoc($result, $connections);
            $isCertain = array_diff_key($connections, $result) === []
                && array_diff($connections, array_intersect_assoc($connections, $result)) === []
                && array_all(
                    $added,
                    static fn (int $parentOrderId, int $childOrderId): bool
                        => TrophyMatcher::areAlike($child[$childOrderId], $parent[$parentOrderId])
                )
                && !array_any(
                    TrophyMatcher::findDoubtfulPairs($child, $parent, $result),
                    static fn (DoubtfulPair $doubtful): bool => isset($added[$doubtful->childOrderId])
                );

            if ($isCertain && count($added) > $mostAdded) {
                $certain = $method;
                $mostAdded = count($added);
            }
        }

        return $certain;
    }
}
