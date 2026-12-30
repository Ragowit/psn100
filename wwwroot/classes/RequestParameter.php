<?php

declare(strict_types=1);

namespace PSN100;

final readonly class RequestParameter
{
    /**
     * Highest page number accepted from a request. Keeps `(page - 1) * limit`
     * well inside the int range so offsets never overflow to float.
     */
    public const int MAX_PAGE = 1_000_000;

    #[\NoDiscard]
    public static function firstScalar(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_first($value);
        }

        return $value;
    }

    #[\NoDiscard]
    public static function lastScalar(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_last($value);
        }

        return $value;
    }

    /**
     * Parse common request/query boolean representations.
     *
     * Treats empty strings and the values "0", "false", "off", and "no"
     * (case-insensitive) as false. Unexpected non-scalar types are false.
     */
    #[\NoDiscard]
    public static function toBool(mixed $value): bool
    {
        return match (true) {
            $value === null => false,
            is_bool($value) => $value,
            is_int($value) => $value !== 0,
            !is_string($value) && !is_numeric($value) => false,
            default => !in_array(
                ((string) $value) |> trim(...) |> strtolower(...),
                ['', '0', 'false', 'off', 'no'],
                true,
            ),
        };
    }

    /**
     * Parse a text, such as what a visitor searches for. A list gives an empty text.
     */
    #[\NoDiscard]
    public static function toText(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * Parse the order that a list is sorted by. Old links can have the name that the difficulty had before.
     *
     * @template T of ListSort
     * @param class-string<T> $sort
     * @return ?T null when the list can't be sorted that way
     */
    #[\NoDiscard]
    public static function toSort(string $sort, mixed $value): ?ListSort
    {
        $value = self::toText($value) |> strtolower(...);

        return $sort::tryFrom(str_replace(['in-game-rarity', 'in_game_rarity'], 'difficulty', $value));
    }

    /**
     * Parse the ID of a row. Anything but a positive whole number gives null.
     */
    #[\NoDiscard]
    public static function toPositiveInt(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            $value = ctype_digit($value) ? (int) $value : null;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * Parse a page number from a request value.
     *
     * Non-numeric values give 1. Numeric values are truncated and clamped to
     * 1..MAX_PAGE, so huge values such as "9223372036854775807" or "1e400"
     * cannot overflow later offset arithmetic.
     */
    #[\NoDiscard]
    public static function toPage(mixed $value): int
    {
        $value = self::firstScalar($value);

        if (is_int($value)) {
            return self::clampPage($value);
        }

        if ((!is_string($value) && !is_float($value)) || !is_numeric($value)) {
            return 1;
        }

        $number = (float) $value;

        return match (true) {
            is_nan($number), $number < 1 => 1,
            $number >= self::MAX_PAGE => self::MAX_PAGE,
            default => (int) $number,
        };
    }

    #[\NoDiscard]
    public static function clampPage(int $page): int
    {
        return min(max($page, 1), self::MAX_PAGE);
    }
}
