<?php

declare(strict_types=1);

namespace PSN100\Catalog;

/**
 * Describes where two workers' versions of a title differ, in a form short enough for the log.
 */
final readonly class TitleDifference
{
    private const int MAX_DIFFERENCES = 5;

    /** Room for Sony's icon addresses, so that both icons can be opened from the log. */
    private const int MAX_VALUE_LENGTH = 160;

    /** How much of the shared beginning is kept when a longer value is shortened. */
    private const int SHARED_LENGTH = 20;

    /**
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     * @return list<string>
     */
    #[\NoDiscard]
    public static function describe(array $expected, array $actual): array
    {
        $differences = self::collect($expected, $actual, '');
        $hidden = count($differences) - self::MAX_DIFFERENCES;

        if ($hidden <= 0) {
            return $differences;
        }

        return [...array_slice($differences, 0, self::MAX_DIFFERENCES), sprintf('%d more', $hidden)];
    }

    /**
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     * @return list<string>
     */
    private static function collect(array $expected, array $actual, string $path): array
    {
        $differences = [];

        foreach (array_keys($expected + $actual) as $key) {
            $keyPath = $path === '' ? (string) $key : $path . '.' . $key;
            $expectedValue = $expected[$key] ?? null;
            $actualValue = $actual[$key] ?? null;

            if (is_array($expectedValue) && is_array($actualValue)) {
                array_push($differences, ...self::collect($expectedValue, $actualValue, $keyPath));
            } elseif (
                $expectedValue !== $actualValue
                || array_key_exists($key, $expected) !== array_key_exists($key, $actual)
            ) {
                $differences[] = $keyPath . ': '
                    . self::compareValues(self::formatValue($expected, $key), self::formatValue($actual, $key));
            }
        }

        return $differences;
    }

    /**
     * Long values lose the beginning that they share, or the part that differs could be cut off.
     */
    private static function compareValues(string $expected, string $actual): string
    {
        $sharedBytes = strspn($expected ^ $actual, "\0");
        $sharedLength = mb_strlen(mb_strcut($expected, 0, $sharedBytes, 'UTF-8'), 'UTF-8');
        $start = max(0, $sharedLength - self::SHARED_LENGTH);

        return self::shorten($expected, $start) . ' vs ' . self::shorten($actual, $start);
    }

    private static function shorten(string $value, int $start): string
    {
        if ($start > 0 && mb_strwidth($value, 'UTF-8') > self::MAX_VALUE_LENGTH) {
            $value = '…' . mb_substr($value, $start, null, 'UTF-8');
        }

        return mb_strimwidth($value, 0, self::MAX_VALUE_LENGTH, '…', 'UTF-8');
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function formatValue(array $payload, string|int $key): string
    {
        if (!array_key_exists($key, $payload)) {
            return '(missing)';
        }

        return json_encode(
            $payload[$key],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );
    }
}
