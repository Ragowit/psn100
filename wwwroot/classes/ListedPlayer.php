<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What the lists of players show of each of them.
 */
final readonly class ListedPlayer
{
    /**
     * What fromRow() reads, from player p.
     */
    public const string COLUMNS = 'p.account_id, p.online_id, p.avatar_url, p.country,'
        . ' p.trophy_count_npwr < p.trophy_count_sony AS has_hidden_trophies';

    /**
     * @param bool $hasHiddenTrophies whether the player has more trophies than those that the site can see
     */
    public function __construct(
        public string $accountId,
        public string $onlineId,
        public string $avatarUrl = '',
        public string $country = '',
        public bool $hasHiddenTrophies = false,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            (string) $row['account_id'],
            (string) $row['online_id'],
            (string) $row['avatar_url'],
            (string) $row['country'],
            (bool) $row['has_hidden_trophies'],
        );
    }

    /**
     * The mark of a player with hidden trophies, as HTML. Empty for the others.
     */
    #[\NoDiscard]
    public function renderHiddenMark(): string
    {
        return $this->hasHiddenTrophies ? '<span style="color: #9d9d9d; font-weight: bold;">(H)</span>' : '';
    }
}
