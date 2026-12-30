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

    public function getTotal(): int
    {
        return $this->bronze + $this->silver + $this->gold + $this->platinum;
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

    /**
     * The counts with an icon each, as HTML.
     *
     * @param ?self $total the trophies there are, when these are the ones that a player has earned
     * @param bool $withPlatinum false for DLC, where only the base game has a platinum trophy
     */
    #[\NoDiscard]
    public function render(?self $total = null, bool $withPlatinum = true): string
    {
        $html = [];

        foreach (array_reverse(TrophyType::cases()) as $type) {
            if ($type === TrophyType::Platinum && !$withPlatinum) {
                continue;
            }

            $count = $this->get($type) . ($total === null ? '' : '/' . $total->get($type));
            $html[] = "<img src=\"{$type->iconPath()}\" alt=\"{$type->label()}\" height=\"18\">"
                . " <span class=\"trophy-{$type->value}\">{$count}</span>";
        }

        return implode(' &bull; ', $html);
    }

    private function get(TrophyType $type): int
    {
        return match ($type) {
            TrophyType::Bronze => $this->bronze,
            TrophyType::Silver => $this->silver,
            TrophyType::Gold => $this->gold,
            TrophyType::Platinum => $this->platinum,
        };
    }
}
