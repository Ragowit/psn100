<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PSN100\Catalog\CatalogUpdate;
use PSN100\Catalog\StoredTitle;
use PSN100\TrophyGroupId;

/**
 * Finds out what a merged game, the parent, has to change to look like one of its versions, the child.
 *
 * The numbers of the groups and trophies don't tell which of them belong together. Every version can have its own
 * order, and some lists are only a part of the game. What counts is which trophies are connected already. For the
 * others it is their names, texts and pictures. A trophy that the merged game doesn't have is added to it.
 */
final readonly class GameCopyPlanner
{
    /** The columns of a trophy that follow the child. The parent's trophies stay in their groups and places. */
    private const array TROPHY_COLUMNS = [
        'hidden' => true,
        'type' => true,
        'name' => true,
        'detail' => true,
        'icon_url' => true,
        'progress_target_value' => true,
        'reward_name' => true,
        'reward_image_url' => true,
    ];

    /** The groups of a list that is only a part of the game get their ids from the next even hundred. */
    private const int GROUP_BLOCK = 100;

    private const string MAIN_LIST = TrophyGroupId::Default->value;

    /**
     * @param array<int, int> $connections the parent's order ids by the child's, for the trophies that are known to be
     *     the same
     * @throws MergeException when the two hardly have any trophies in common
     */
    public function plan(
        StoredTitle $child,
        StoredTitle $parent,
        array $connections,
        bool $copiesIcon = true,
        bool $copiesSetVersion = true,
    ): GameCopyPlan {
        $pairs = array_intersect(array_intersect_key($connections, $child->trophies), array_keys($parent->trophies));
        $pairs += TrophyMatcher::pairRest($child->trophies, $parent->trophies, $pairs, TrophyKey::placeAndName(...));
        $pairs += TrophyMatcher::pairRest($child->trophies, $parent->trophies, $pairs, TrophyKey::nameAndDetail(...));

        $childGroups = self::groupTrophies($child);
        $parentGroups = self::groupTrophies($parent);
        $groupIds = self::matchGroups($childGroups, $parentGroups, $pairs);

        foreach ($groupIds as $childGroupId => $parentGroupId) {
            $childTrophies = $childGroups[$childGroupId];
            $parentTrophies = $parentGroups[$parentGroupId];
            $pairs += self::pairEqualNames($childTrophies, $parentTrophies, $pairs);
            $pairs += TrophyMatcher::pairRest($childTrophies, $parentTrophies, $pairs, TrophyKey::typeAndIcon(...));
            $pairs += TrophyMatcher::pairRest($childTrophies, $parentTrophies, $pairs, TrophyKey::numberAndDetail(...));
        }

        if (isset($childGroups[self::MAIN_LIST], $parentGroups[self::MAIN_LIST])) {
            self::requireSameGame($childGroups[self::MAIN_LIST], $pairs);
        }

        foreach (array_keys(array_diff_key($childGroups, $groupIds)) as $childGroupId) {
            $groupIds[$childGroupId] = self::newGroupId($childGroupId, $childGroups, $parentGroups, $groupIds);
        }

        return self::createPlan($child, $parent, $pairs, $groupIds, $copiesIcon, $copiesSetVersion);
    }

    /**
     * @param array<int, int> $pairs
     * @param array<array-key, string> $groupIds the parent's group ids by the child's
     */
    private static function createPlan(
        StoredTitle $child,
        StoredTitle $parent,
        array $pairs,
        array $groupIds,
        bool $copiesIcon,
        bool $copiesSetVersion,
    ): GameCopyPlan {
        $title = array_intersect_key($child->title ?? [], array_filter([
            'detail' => true,
            'icon_url' => $copiesIcon,
            'set_version' => $copiesSetVersion,
        ]));
        $groups = [];
        $trophies = [];
        $statuses = [];

        foreach ($groupIds as $childGroupId => $parentGroupId) {
            if ((string) $childGroupId === $parentGroupId) {
                $groups[$parentGroupId] = $child->groups[$childGroupId];
            } elseif ($parentGroupId !== self::MAIN_LIST) {
                $groups[$parentGroupId] ??= $child->groups[$childGroupId];
            }
        }

        $nextOrderId = max([-1, ...array_keys($child->trophies), ...array_keys($parent->trophies)]) + 1;

        foreach ($child->trophies as $childOrderId => $trophy) {
            $orderId = $pairs[$childOrderId]
                ?? (isset($parent->trophies[$childOrderId]) ? $nextOrderId++ : $childOrderId);
            $stored = $parent->trophies[$orderId] ?? null;
            $pairs[$childOrderId] = $orderId;
            $trophies[$orderId] ??= [
                'group_id' => $stored['group_id'] ?? $groupIds[(string) $trophy['group_id']],
                ...array_intersect_key($trophy, self::TROPHY_COLUMNS),
            ];
            $statuses[$orderId] ??= (int) $trophy['status'];
        }

        ksort($pairs);
        ksort($groups);
        ksort($trophies);

        $statuses = array_filter(
            $statuses,
            static fn (int $status, int $orderId): bool => $status
                !== (int) ($parent->trophies[$orderId]['status'] ?? 0),
            ARRAY_FILTER_USE_BOTH
        );

        return new GameCopyPlan(new CatalogUpdate($parent, $title, $groups, $trophies), $statuses, $pairs);
    }

    /**
     * Finds out which groups the child and the parent have in common. Their trophies tell.
     *
     * @param array<array-key, array<int, array<string, int|string|null>>> $childGroups
     * @param array<array-key, array<int, array<string, int|string|null>>> $parentGroups
     * @param array<int, int> $pairs
     * @return array<array-key, string> the parent's group ids by the child's
     */
    private static function matchGroups(array $childGroups, array $parentGroups, array $pairs): array
    {
        $groupIds = [];

        foreach ($childGroups as $childGroupId => $childTrophies) {
            $groupIds += self::findGroup($childGroupId, $parentGroups, static function (array $parentTrophies) use (
                $childTrophies,
                $pairs
            ): int {
                $orderIds = array_intersect_key($pairs, $childTrophies);
                $common = count(array_intersect($orderIds, array_keys($parentTrophies)));

                // One of the groups can have trophies that the other lacks, but not both.
                return $common * 2 < min(count($childTrophies), count($parentTrophies)) ? 0 : $common;
            });
        }

        if (isset($childGroups[self::MAIN_LIST], $parentGroups[self::MAIN_LIST])) {
            $groupIds += [self::MAIN_LIST => self::MAIN_LIST];
        }

        foreach (array_diff_key($childGroups, $groupIds) as $childGroupId => $childTrophies) {
            $unusedGroups = array_diff_key($parentGroups, array_flip($groupIds));
            $groupIds += self::findGroup($childGroupId, $unusedGroups, static function (array $parentTrophies) use (
                $childTrophies
            ): int {
                $common = count(self::pairEqualNames($childTrophies, $parentTrophies, []));

                // The names alone say less.
                return $common * 2 < max(count($childTrophies), count($parentTrophies)) ? 0 : $common;
            });
        }

        return $groupIds;
    }

    /**
     * @param array<array-key, array<int, array<string, int|string|null>>> $parentGroups
     * @param \Closure(array<int, array<string, int|string|null>>): int $countCommonTrophies
     * @return array<array-key, string> the group with the most trophies in common by the child's group id, or nothing
     */
    private static function findGroup(
        int|string $childGroupId,
        array $parentGroups,
        \Closure $countCommonTrophies,
    ): array {
        $counts = array_filter(array_map($countCommonTrophies, $parentGroups));

        if ($counts === []) {
            return [];
        }

        $largest = max($counts);

        // The numbers of the groups only decide between equals.
        return [$childGroupId => (string) (($counts[$childGroupId] ?? 0) === $largest
            ? $childGroupId
            : array_search($largest, $counts, true))];
    }

    /**
     * A group in a list that is the whole game keeps its id, unless the parent has another group there. The ids in a
     * list that is only a part of the game start over from the first add-on, so its groups get a block of their own.
     *
     * @param array<array-key, array<int, array<string, int|string|null>>> $childGroups
     * @param array<array-key, array<int, array<string, int|string|null>>> $parentGroups
     * @param array<array-key, string> $groupIds the parent's group ids by the child's, so far
     */
    private static function newGroupId(
        int|string $childGroupId,
        array $childGroups,
        array $parentGroups,
        array $groupIds,
    ): string {
        if (!ctype_digit((string) $childGroupId)) {
            return (string) $childGroupId;
        }

        $taken = $parentGroups + array_flip($groupIds);
        $offsets = isset($childGroups[self::MAIN_LIST]) ? [0] : [];

        foreach ($groupIds as $otherGroupId => $parentGroupId) {
            $offset = (int) $parentGroupId - (int) $otherGroupId;

            if (ctype_digit($parentGroupId) && $offset % self::GROUP_BLOCK === 0) {
                $offsets[] = $offset;
            }
        }

        $highestGroupId = max([0, ...array_map(intval(...), array_keys($taken))]);
        $offsets[] = (intdiv($highestGroupId, self::GROUP_BLOCK) + 1) * self::GROUP_BLOCK;
        $offset = array_find(
            $offsets,
            static fn (int $offset): bool => !isset($taken[self::formatGroupId($offset + (int) $childGroupId)])
        );

        return self::formatGroupId($offset + (int) $childGroupId);
    }

    private static function formatGroupId(int $number): string
    {
        return str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Without this, a wrong id would fill a merged game with the trophies of another game.
     *
     * @param array<int, array<string, int|string|null>> $mainList
     * @param array<int, int> $pairs
     */
    private static function requireSameGame(array $mainList, array $pairs): void
    {
        $known = count(array_intersect_key($mainList, $pairs));

        if ($known * 2 < count($mainList)) {
            throw new MergeException(sprintf(
                'Only %d of the %d trophies in the main list are in the merged game, so nothing was copied. '
                    . 'Merge the games first.',
                $known,
                count($mainList)
            ));
        }
    }

    /**
     * Pairs the trophies that are in no pair yet by name. When several have the same, the first belongs to the first.
     *
     * @param array<int, array<string, int|string|null>> $childTrophies
     * @param array<int, array<string, int|string|null>> $parentTrophies
     * @param array<int, int> $pairs
     * @return array<int, int>
     */
    private static function pairEqualNames(array $childTrophies, array $parentTrophies, array $pairs): array
    {
        $orderIds = [];
        $newPairs = [];

        foreach (array_diff_key($parentTrophies, array_flip($pairs)) as $orderId => $trophy) {
            $orderIds[(string) TrophyKey::name($orderId, $trophy)][] = $orderId;
        }

        foreach (array_diff_key($childTrophies, $pairs) as $orderId => $trophy) {
            $name = (string) TrophyKey::name($orderId, $trophy);

            if (($orderIds[$name] ?? []) !== []) {
                $newPairs[$orderId] = array_shift($orderIds[$name]);
            }
        }

        return $newPairs;
    }

    /**
     * @return array<array-key, array<int, array<string, int|string|null>>> the trophies by group id and order id
     */
    private static function groupTrophies(StoredTitle $title): array
    {
        $groups = [];

        foreach ($title->trophies as $orderId => $trophy) {
            $groups[(string) $trophy['group_id']][$orderId] = $trophy;
        }

        return $groups;
    }
}
