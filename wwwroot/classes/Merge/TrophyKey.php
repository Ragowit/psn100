<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PSN100\Image\PsnImageType;

/**
 * What two trophies can have in common when they are the same trophy in two versions of a game. Every function takes a
 * trophy's order id and its row from StoredTitle, and returns null when the trophy gives nothing to go by.
 */
final readonly class TrophyKey
{
    /** What tells that two trophies are the same, even if it is the only thing that they have in common. */
    public const array SIGNS = [self::name(...), self::detail(...), self::icon(...)];

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function place(int $orderId, array $trophy): string
    {
        return $trophy['group_id'] . '/' . $orderId;
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function name(int $orderId, array $trophy): ?string
    {
        return self::normalize($trophy['name']);
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function detail(int $orderId, array $trophy): ?string
    {
        return self::normalize($trophy['detail']);
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function icon(int $orderId, array $trophy): ?string
    {
        return in_array($trophy['icon_url'], ['', PsnImageType::NO_FILE], true) ? null : (string) $trophy['icon_url'];
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function placeAndName(int $orderId, array $trophy): ?string
    {
        return self::join(self::place($orderId, $trophy), self::name($orderId, $trophy));
    }

    /**
     * For the trophies that share their name with others.
     *
     * @param array<string, int|string|null> $trophy
     */
    public static function nameAndDetail(int $orderId, array $trophy): ?string
    {
        return self::join(self::name($orderId, $trophy), self::detail($orderId, $trophy));
    }

    /**
     * @param array<string, int|string|null> $trophy
     */
    public static function typeAndIcon(int $orderId, array $trophy): ?string
    {
        return self::join((string) $trophy['type'], self::icon($orderId, $trophy));
    }

    /**
     * For a trophy with a new name.
     *
     * @param array<string, int|string|null> $trophy
     */
    public static function numberAndDetail(int $orderId, array $trophy): ?string
    {
        return self::join($orderId . '/' . $trophy['type'], self::detail($orderId, $trophy));
    }

    /**
     * @return string|null null when a part is missing
     */
    private static function join(?string $first, ?string $second): ?string
    {
        return $first === null || $second === null ? null : $first . "\0" . $second;
    }

    /**
     * The versions of a game don't always agree on capital letters and spaces.
     */
    private static function normalize(int|string|null $text): ?string
    {
        $text = mb_strtolower(trim((string) $text), 'UTF-8');

        return $text === '' ? null : $text;
    }
}
