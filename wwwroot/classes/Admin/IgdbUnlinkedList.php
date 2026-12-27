<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\GameAvailabilityStatus;
use PSN100\Igdb\IgdbMatchResult;

/**
 * A trophy list without an IGDB link, as listed on the IGDB status page.
 */
final readonly class IgdbUnlinkedList
{
    public function __construct(
        public int $gameId,
        public string $npCommunicationId,
        public string $name,
        public string $platform,
        public GameAvailabilityStatus $status,
        public int $owners,
        public ?IgdbMatchResult $lastResult,
        public ?DateTimeImmutable $lastAttemptAt,
        public bool $hasOpenSubmission,
    ) {
    }
}
