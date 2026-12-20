<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * A trophy list that has no IGDB link yet and is due for an automatic match.
 */
final readonly class IgdbMatchCandidate
{
    public function __construct(
        public string $npCommunicationId,
        public string $name,
        public string $platforms,
    ) {
    }
}
