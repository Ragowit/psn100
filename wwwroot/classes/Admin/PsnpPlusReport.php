<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PsnpPlusReport
{
    /**
     * @param PsnpPlusMissingGame[] $missingGames
     * @param PsnpPlusGameDifference[] $gameDifferences
     * @param PsnpPlusFixedGame[] $fixedGames
     */
    public function __construct(
        private array $missingGames,
        private array $gameDifferences,
        private array $fixedGames,
    ) {
    }

    /**
     * @return PsnpPlusMissingGame[]
     */
    public function getMissingGames(): array
    {
        return $this->missingGames;
    }

    public function hasMissingGames(): bool
    {
        return $this->missingGames !== [];
    }

    /**
     * @return PsnpPlusGameDifference[]
     */
    public function getGameDifferences(): array
    {
        return $this->gameDifferences;
    }

    public function hasGameDifferences(): bool
    {
        return $this->gameDifferences !== [];
    }

    /**
     * @return PsnpPlusFixedGame[]
     */
    public function getFixedGames(): array
    {
        return $this->fixedGames;
    }

    public function hasFixedGames(): bool
    {
        return $this->fixedGames !== [];
    }

    /**
     * Number of games listed on the PSNP+ page.
     */
    public function countEntries(): int
    {
        return count($this->missingGames) + count($this->gameDifferences) + count($this->fixedGames);
    }
}
