<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

/**
 * How a player's rank has changed since last week.
 */
final readonly class RankChange
{
    /**
     * @param int|null $places how many places the player has moved up, or null without a rank last week
     */
    private function __construct(private ?int $places)
    {
    }

    /**
     * @param int $rankLastWeek 0 when the player had no rank
     */
    #[\NoDiscard]
    public static function fromRanks(int $rank, int $rankLastWeek): self
    {
        return new self($rankLastWeek === 0 ? null : $rankLastWeek - $rank);
    }

    public function isNew(): bool
    {
        return $this->places === null;
    }

    public function isUp(): bool
    {
        return $this->places !== null && $this->places > 0;
    }

    public function isDown(): bool
    {
        return $this->places !== null && $this->places < 0;
    }

    /**
     * The number of places with a sign, such as +3 when the player has moved up.
     */
    public function getText(): string
    {
        return match ($this->places) {
            null => 'New!',
            0 => '=',
            default => sprintf('%+d', $this->places),
        };
    }

    public function getColor(): ?string
    {
        return match (true) {
            $this->isNew() => null,
            $this->isUp() => '#0bd413',
            $this->isDown() => '#d40b0b',
            default => '#0070d1',
        };
    }

    /**
     * The change in its color, as HTML.
     */
    #[\NoDiscard]
    public function render(): string
    {
        $color = $this->getColor();
        $style = $color === null ? '' : " style=\"color: {$color};\"";

        return "<span{$style}>({$this->getText()})</span>";
    }
}
