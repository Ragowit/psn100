<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * Describes where two decoded PSN payloads differ, in a form short enough for the log.
 */
final readonly class TrophyPayloadDifference
{
    private const int MAX_DIFFERENCES = 5;
    private const int MAX_VALUE_LENGTH = 80;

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
                $differences[] = sprintf(
                    '%s: %s vs %s',
                    $keyPath,
                    self::formatValue($expected, $key),
                    self::formatValue($actual, $key),
                );
            }
        }

        return $differences;
    }

    /**
     * @param array<array-key, mixed> $payload
     */
    private static function formatValue(array $payload, string|int $key): string
    {
        if (!array_key_exists($key, $payload)) {
            return '(missing)';
        }

        $value = json_encode(
            $payload[$key],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR,
        );

        return mb_strimwidth($value, 0, self::MAX_VALUE_LENGTH, '…', 'UTF-8');
    }
}
