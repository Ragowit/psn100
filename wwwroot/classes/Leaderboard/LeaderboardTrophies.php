<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

/**
 * A player's trophies, divided the way a leaderboard does.
 */
final readonly class LeaderboardTrophies
{
    /**
     * @param array<string, int> $counts by the name of the kind, such as Gold or Epic
     */
    private function __construct(private array $counts, private bool $hasIcons)
    {
    }

    /**
     * @param array<string, mixed> $player a row of the table `player`
     */
    #[\NoDiscard]
    public static function fromPlayer(Leaderboard $leaderboard, array $player): self
    {
        return new self(
            array_map(static fn (string $column): int => (int) $player[$column], $leaderboard->getTrophyColumns()),
            $leaderboard === Leaderboard::Trophy
        );
    }

    public function getTotal(): int
    {
        return array_sum($this->counts);
    }

    /**
     * @return list<string> the HTML with the number of trophies of each kind
     */
    public function render(): array
    {
        $html = [];

        foreach ($this->counts as $name => $count) {
            $cssClass = 'trophy-' . strtolower($name);
            $icon = $this->hasIcons ? "<img src=\"/img/{$cssClass}.svg\" alt=\"{$name}\" height=\"18\"> " : '';
            $html[] = $icon . "<span class=\"{$cssClass}\" title=\"{$name}\">" . number_format($count) . '</span>';
        }

        return $html;
    }
}
