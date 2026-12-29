<?php

declare(strict_types=1);

namespace PSN100;

/**
 * A number of trophies of each type.
 */
final readonly class TrophyCounts
{
    public function __construct(
        public int $bronze = 0,
        public int $silver = 0,
        public int $gold = 0,
        public int $platinum = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row columns named after the trophy types
     */
    #[\NoDiscard]
    public static function fromRow(array $row, string $columnPrefix = ''): self
    {
        return new self(
            (int) ($row["{$columnPrefix}bronze"] ?? 0),
            (int) ($row["{$columnPrefix}silver"] ?? 0),
            (int) ($row["{$columnPrefix}gold"] ?? 0),
            (int) ($row["{$columnPrefix}platinum"] ?? 0),
        );
    }

    #[\NoDiscard]
    public function plus(self $other): self
    {
        return new self(
            $this->bronze + $other->bronze,
            $this->silver + $other->silver,
            $this->gold + $other->gold,
            $this->platinum + $other->platinum,
        );
    }

    public function equals(self $other): bool
    {
        return $this->bronze === $other->bronze
            && $this->silver === $other->silver
            && $this->gold === $other->gold
            && $this->platinum === $other->platinum;
    }
}
