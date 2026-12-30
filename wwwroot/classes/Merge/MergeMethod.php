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
}
