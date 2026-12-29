<?php

declare(strict_types=1);

namespace PSN100;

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

    public function shouldDisplayGroup(?TrophyProgress $trophyGroupPlayer): bool
    {
        if (!$this->unearnedOnly || $trophyGroupPlayer === null) {
            return true;
        }

        return !$trophyGroupPlayer->isCompleted();
    }

    public function shouldDisplayTrophy(PlayerTrophy $trophy): bool
    {
        return !$this->unearnedOnly || !$trophy->isEarned;
    }
}
