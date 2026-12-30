<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use DateTimeImmutable;
use Exception;

/**
 * The dates in Sony's answers look like "2024-06-15T10:30:00Z".
 */
final readonly class PsnDate
{
    /**
     * @return string|null The date as it is stored here, or null when Sony has left it out or sent something else.
     */
    #[\NoDiscard]
    public static function toSql(string $date): ?string
    {
        if ($date === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($date)->format('Y-m-d H:i:s');
        } catch (Exception) {
            return null;
        }
    }
}
