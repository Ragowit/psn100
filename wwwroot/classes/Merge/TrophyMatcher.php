<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * Finds out which trophies in two versions of a game are the same. All trophies are rows from StoredTitle by order
 * id, and all pairs are the parent's order ids by the child's.
 */
final readonly class TrophyMatcher
{
    /**
     * Pairs the trophies that share something that no other trophy in either version has.
     *
     * @param array<int, array<string, int|string|null>> $child
     * @param array<int, array<string, int|string|null>> $parent
     * @param \Closure(int, array<string, int|string|null>): ?string $keyOf what they may share, one of TrophyKey
     * @return array<int, int>
     */
    #[\NoDiscard]
    public static function pair(array $child, array $parent, \Closure $keyOf): array
    {
        $parentOrderIds = self::findUniqueKeys($parent, $keyOf);
        $pairs = [];

        foreach (self::findUniqueKeys($child, $keyOf) as $key => $childOrderId) {
            if (isset($parentOrderIds[$key])) {
                $pairs[$childOrderId] = $parentOrderIds[$key];
            }
        }

        return $pairs;
    }

    /**
     * Pairs the trophies that are in no pair yet, see pair().
     *
     * @param array<int, array<string, int|string|null>> $child
     * @param array<int, array<string, int|string|null>> $parent
     * @param array<int, int> $pairs
     * @param \Closure(int, array<string, int|string|null>): ?string $keyOf
     * @return array<int, int> the new pairs
     */
    #[\NoDiscard]
    public static function pairRest(array $child, array $parent, array $pairs, \Closure $keyOf): array
    {
        return array_diff(array_diff_key(self::pair($child, $parent, $keyOf), $pairs), $pairs);
    }

    /**
     * Pairs the trophies that have the same name, or else the same text or picture, see pair().
     *
     * @param array<int, array<string, int|string|null>> $child
     * @param array<int, array<string, int|string|null>> $parent
     * @return array<int, int>
     */
    #[\NoDiscard]
    public static function pairAlike(array $child, array $parent): array
    {
        $pairs = [];

        foreach (TrophyKey::SIGNS as $keyOf) {
            $pairs += self::pairRest($child, $parent, $pairs, $keyOf);
        }

        return $pairs;
    }

    /**
     * Whether two trophies have the same name, text or picture.
     *
     * @param array<string, int|string|null> $child
     * @param array<string, int|string|null> $parent
     */
    #[\NoDiscard]
    public static function areAlike(array $child, array $parent): bool
    {
        return array_any(
            TrophyKey::SIGNS,
            static fn (\Closure $keyOf): bool => $keyOf(0, $child) !== null && $keyOf(0, $child) === $keyOf(0, $parent)
        );
    }

    /**
     * Finds the pairs that a person should look at: the name, text or picture of one of the trophies is that of
     * another trophy in the other version, and none of them speaks for the pair. A version in another language gives
     * nothing to go by.
     *
     * @param array<int, array<string, int|string|null>> $child
     * @param array<int, array<string, int|string|null>> $parent
     * @param array<int, int> $pairs
     * @return list<DoubtfulPair>
     */
    #[\NoDiscard]
    public static function findDoubtfulPairs(array $child, array $parent, array $pairs): array
    {
        $parentSigns = array_map(
            static fn (\Closure $keyOf): array => self::pair($child, $parent, $keyOf),
            TrophyKey::SIGNS
        );
        $childSigns = array_map(array_flip(...), $parentSigns);
        $doubtful = [];

        foreach ($pairs as $childOrderId => $parentOrderId) {
            $parentOrderIds = array_column($parentSigns, $childOrderId);
            // The parent's trophy can have a second one from the same version, when a person has decided so.
            $childOrderIds = array_filter(
                array_column($childSigns, $parentOrderId),
                static fn (int $orderId): bool => ($pairs[$orderId] ?? null) !== $parentOrderId
            );

            if (
                !in_array($parentOrderId, $parentOrderIds, true)
                && ($parentOrderIds !== [] || $childOrderIds !== [])
            ) {
                $doubtful[] = new DoubtfulPair(
                    $childOrderId,
                    $parentOrderId,
                    array_first($parentOrderIds),
                    array_first($childOrderIds)
                );
            }
        }

        return $doubtful;
    }

    /**
     * @param array<int, array<string, int|string|null>> $trophies
     * @param \Closure(int, array<string, int|string|null>): ?string $keyOf
     * @return array<array-key, int> order ids by key
     */
    private static function findUniqueKeys(array $trophies, \Closure $keyOf): array
    {
        $orderIds = [];

        foreach ($trophies as $orderId => $trophy) {
            $key = $keyOf($orderId, $trophy);

            if ($key !== null) {
                $orderIds[$key][] = $orderId;
            }
        }

        return array_map(
            array_first(...),
            array_filter($orderIds, static fn (array $sameKey): bool => count($sameKey) === 1)
        );
    }
}
