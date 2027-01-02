<?php

declare(strict_types=1);

namespace PSN100;

/**
 * A player's level, and how much of the way to the next one the player has come.
 */
final readonly class PlayerLevel
{
    /**
     * @param int $progress in percent
     */
    public function __construct(private int $level, private int $progress)
    {
    }

    /**
     * Such as 401.05 for a player with 5 percent of the next level.
     */
    #[\NoDiscard]
    public function getText(): string
    {
        return sprintf('%d.%02d', $this->level, $this->progress);
    }

    #[\NoDiscard]
    public function render(): string
    {
        $level = number_format($this->level);

        return <<<HTML
            <img src="/img/star.svg" class="mb-1" alt="Level" title="Level" height="18"> {$level}
            <div class="progress" role="progressbar" aria-label="Level progress" title="{$this->progress}%"
                aria-valuenow="{$this->progress}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar bg-primary" style="width: {$this->progress}%"></div>
            </div>
            HTML;
    }
}
