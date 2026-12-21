<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\Igdb\IgdbMatchResult;

/**
 * The latest automatic match attempt for one trophy list.
 */
final readonly class IgdbStatusAttempt
{
    public function __construct(
        public string $npCommunicationId,
        public int $gameId,
        public string $gameName,
        public string $platform,
        public IgdbMatchResult $result,
        public int $matchingGames,
        public DateTimeImmutable $attemptedAt,
        public ?int $linkedIgdbGameId,
        public ?string $linkedIgdbName,
        public ?string $linkedIgdbUrl,
    ) {
    }
}
