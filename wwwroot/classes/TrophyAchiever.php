<?php

declare(strict_types=1);

namespace PSN100;

/**
 * A player who has earned a trophy.
 */
final readonly class TrophyAchiever
{
    public function __construct(
        public ListedPlayer $player,
        public ?string $earnedDate = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            ListedPlayer::fromRow($row),
            $row['earned_date'] === null ? null : (string) $row['earned_date'],
        );
    }
}
