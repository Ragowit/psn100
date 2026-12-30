<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use Exception;

/**
 * Pure helpers for Sony's trophy title timestamps, and for keeping track of the titles that
 * have been retried because of an invalid one.
 */
final readonly class PlayerScanTitleMetadataHelper
{
    public function gameTimestampsMatch(string $sonyTimestamp, string $dbTimestamp): bool
    {
        $sonyLastUpdatedDate = $this->parseDateTime($sonyTimestamp);

        if ($sonyLastUpdatedDate === null) {
            return false;
        }

        $dbLastUpdatedDate = $this->parseDateTime($dbTimestamp);

        if ($dbLastUpdatedDate === null) {
            return false;
        }

        return $sonyLastUpdatedDate->getTimestamp() === $dbLastUpdatedDate->getTimestamp()
            && $sonyLastUpdatedDate->format('u') === $dbLastUpdatedDate->format('u');
    }

    public function isValidSonyLastUpdatedDateTime(string $value): bool
    {
        return $this->formatDateTimeForDatabase($value) !== null;
    }

    public function buildInvalidTitleDateRetryKey(string $onlineId, string $npCommunicationId): string
    {
        return $onlineId . ':' . $npCommunicationId;
    }

    /**
     * @param array<string, bool> $retryTracker
     */
    public function shouldRetryInvalidTitleLastUpdatedDate(
        array $retryTracker,
        string $onlineId,
        string $npCommunicationId
    ): bool {
        return !($retryTracker[$this->buildInvalidTitleDateRetryKey($onlineId, $npCommunicationId)] ?? false);
    }

    /**
     * @param array<string, bool> $retryTracker
     */
    public function markInvalidTitleLastUpdatedDateRetried(
        array &$retryTracker,
        string $onlineId,
        string $npCommunicationId
    ): void {
        $retryTracker[$this->buildInvalidTitleDateRetryKey($onlineId, $npCommunicationId)] = true;
    }

    /**
     * @param array<string, bool> $retryTracker
     */
    public function clearInvalidTitleDateRetriesForPlayer(array &$retryTracker, string $onlineId): void
    {
        $prefix = $onlineId . ':';

        foreach (array_keys($retryTracker) as $retryKey) {
            if (str_starts_with($retryKey, $prefix)) {
                unset($retryTracker[$retryKey]);
            }
        }
    }

    public function formatDateTimeForDatabase(?string $value): ?string
    {
        $dateTime = $this->parseDateTime($value);

        return $dateTime?->format('Y-m-d H:i:s');
    }

    #[\NoDiscard]
    public function parseDateTime(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}
