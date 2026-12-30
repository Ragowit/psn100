<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PSN100\Catalog\StoredTitle;

/**
 * How alike two titles with the same name are. Only versions of a game with exactly the same trophies are merged
 * without a person looking at them.
 */
enum VersionSimilarity
{
    case Different;
    case SameOrder;
    case OtherOrder;

    /** The same trophies in another order, and some of them have the same name and text as another. */
    case Ambiguous;

    #[\NoDiscard]
    public static function compare(StoredTitle $left, StoredTitle $right): self
    {
        $leftTexts = self::listTexts($left);

        if ($leftTexts === [] || $leftTexts !== self::listTexts($right)) {
            return self::Different;
        }

        $samePlaces = TrophyMatcher::pair(
            $left->trophies,
            $right->trophies,
            static fn (int $orderId, array $trophy): string => TrophyKey::place($orderId, $trophy)
                . "\0" . self::describe($orderId, $trophy)
        );

        return match (count($leftTexts)) {
            count($samePlaces) => self::SameOrder,
            count(MergeMethod::Name->pair($left->trophies, $right->trophies)) => self::OtherOrder,
            default => self::Ambiguous,
        };
    }

    /**
     * @return MergeMethod|null null when the trophies can't be paired for sure
     */
    public function mergeMethod(): ?MergeMethod
    {
        return match ($this) {
            self::SameOrder => MergeMethod::Order,
            self::OtherOrder => MergeMethod::Name,
            self::Different, self::Ambiguous => null,
        };
    }

    /**
     * @return list<string> the names and details of the title's trophies, in an order that is the same for all titles
     */
    private static function listTexts(StoredTitle $title): array
    {
        $texts = array_map(self::describe(...), array_keys($title->trophies), $title->trophies);
        sort($texts, SORT_STRING);

        return $texts;
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    private static function describe(int $orderId, array $trophy): string
    {
        return TrophyKey::name($orderId, $trophy) . "\0" . TrophyKey::detail($orderId, $trophy);
    }
}
