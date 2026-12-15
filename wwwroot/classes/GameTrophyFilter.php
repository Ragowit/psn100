<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\GameTrophyGroupPlayer;
use PSN100\Game\GameTrophyRow;

final readonly class GameTrophyFilter
{
    private function __construct(private bool $unearnedOnly)
    {
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromQueryParameters(array $queryParameters, bool $allowUnearnedFilter): self
    {
        if (!$allowUnearnedFilter) {
            return new self(false);
        }

        $unearnedOnly = RequestParameter::toBool($queryParameters['unearned'] ?? null);

        return new self($unearnedOnly);
    }

    public function shouldShowUnearnedOnly(): bool
    {
        return $this->unearnedOnly;
    }

    public function shouldDisplayGroup(?GameTrophyGroupPlayer $trophyGroupPlayer): bool
    {
        if (!$this->unearnedOnly || $trophyGroupPlayer === null) {
            return true;
        }

        return !$trophyGroupPlayer->isComplete();
    }

    /**
     * @param array<string, mixed>|GameTrophyRow $trophy
     */
    public function shouldDisplayTrophy(array|GameTrophyRow $trophy): bool
    {
        if (!$this->unearnedOnly) {
            return true;
        }

        if ($trophy instanceof GameTrophyRow) {
            return !$trophy->isEarned();
        }

        return (int) ($trophy['earned'] ?? 0) !== 1;
    }
}
