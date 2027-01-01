<?php

declare(strict_types=1);

namespace PSN100\PsnpPlus;

use DateTimeImmutable;

/**
 * What isn't the same here as on PSNP+.
 */
final readonly class PsnpPlusReport
{
    /**
     * @param DateTimeImmutable $downloadedAt when PSNP+ was asked for its list
     * @param list<int> $missingGames the PSNProfiles ids on the list that none of our games has
     * @param list<int> $hiddenGames more of them, that the admin has hidden
     * @param list<PsnpPlusDifference> $differences
     * @param list<PsnpPlusDifference> $unlistedGames the games with unobtainable trophies that aren't on the list
     */
    public function __construct(
        public DateTimeImmutable $downloadedAt,
        public array $missingGames,
        public array $hiddenGames,
        public array $differences,
        public array $unlistedGames,
    ) {
    }

    /**
     * How many games the admin has something to do with.
     */
    public function countGames(): int
    {
        return count($this->missingGames) + count($this->differences) + count($this->unlistedGames);
    }
}
