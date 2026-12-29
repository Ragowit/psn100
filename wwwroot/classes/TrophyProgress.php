<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What a player has earned of a game or a trophy group.
 */
final readonly class TrophyProgress
{
    public function __construct(
        public TrophyCounts $trophies,
        public int $percent,
    ) {
    }

    /**
     * @param array<string, mixed> $row the columns bronze, silver, gold, platinum and progress
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(TrophyCounts::fromRow($row), (int) ($row['progress'] ?? 0));
    }

    public function isCompleted(): bool
    {
        return $this->percent >= 100;
    }

    /**
     * @param string $color a class with the color of the bar, such as bg-success
     */
    #[\NoDiscard]
    public function renderBar(string $color = ''): string
    {
        $class = $color === '' ? 'progress-bar' : "progress-bar {$color}";

        return <<<HTML
            <div class="progress" role="progressbar" aria-label="Trophy progress"
                aria-valuenow="{$this->percent}" aria-valuemin="0" aria-valuemax="100">
                <div class="{$class}" style="width: {$this->percent}%">{$this->percent}%</div>
            </div>
            HTML;
    }
}
