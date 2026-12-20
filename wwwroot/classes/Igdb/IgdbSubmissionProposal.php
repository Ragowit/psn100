<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * One IGDB game proposed for a trophy list, with how many visitors named it.
 */
final readonly class IgdbSubmissionProposal
{
    public function __construct(
        public ?int $igdbGameId,
        public string $reference,
        public ?string $igdbName,
        public string $igdbUrl,
        public string $igdbPlatforms,
        public IgdbLookupStatus $lookupStatus,
        public int $count,
        public bool $rejectedBefore,
    ) {
    }
}
