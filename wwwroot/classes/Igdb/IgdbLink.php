<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use DateTimeImmutable;

final readonly class IgdbLink
{
    public function __construct(
        public string $npCommunicationId,
        public int $igdbGameId,
        public IgdbLinkSource $source,
        public DateTimeImmutable $linkedAt,
        public bool $missingOnIgdb,
        public ?string $igdbGameName,
        public ?string $igdbGameUrl,
    ) {
    }

    public function isFetched(): bool
    {
        return $this->igdbGameName !== null;
    }
}
