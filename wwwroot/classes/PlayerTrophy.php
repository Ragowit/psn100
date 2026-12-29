<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;

/**
 * A trophy, with what the player whose trophies a page shows has earned of it. That is nothing when no player is shown.
 */
final readonly class PlayerTrophy
{
    public function __construct(
        public Trophy $trophy,
        public bool $isEarned = false,
        public ?string $earnedDate = null,
        public int $progress = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row can also have earned, earned_date and progress from trophy_earned
     * @param ?Game $game when the row doesn't have it
     */
    #[\NoDiscard]
    public static function fromRow(array $row, ?Game $game = null): self
    {
        return new self(
            Trophy::fromRow($row, $game ?? Game::fromRow($row)),
            (bool) ($row['earned'] ?? false),
            isset($row['earned_date']) ? (string) $row['earned_date'] : null,
            (int) ($row['progress'] ?? 0),
        );
    }

    /**
     * What to do for the trophy, how far the player has come and the reward, as HTML.
     */
    #[\NoDiscard]
    public function renderDetails(): string
    {
        $html = $this->trophy->detail |> Html::escape(...) |> nl2br(...);
        $target = $this->trophy->progressTarget;

        if ($target !== null) {
            $html .= '<br><b>' . ($this->isEarned ? $target : $this->progress) . "/{$target}</b>";
        }

        if ($this->trophy->rewardName !== null && $this->trophy->rewardImageUrl !== null) {
            $html .= sprintf(
                '<br>Reward: <a href="%s">%s</a>',
                Html::escape("/img/reward/{$this->trophy->rewardImageUrl}"),
                Html::escape($this->trophy->rewardName)
            );
        }

        return $html;
    }

    /**
     * When the player earned the trophy, as HTML. Empty when it isn't earned.
     */
    #[\NoDiscard]
    public function renderEarnedBadge(): string
    {
        if (!$this->isEarned) {
            return '';
        }

        return sprintf(
            '<span class="badge rounded-pill text-bg-success js-localized-date" %s></span>',
            $this->earnedDate === null
                ? 'data-fallback="Earned"'
                : 'data-prefix="Earned " data-timestamp="' . Html::escape($this->earnedDate) . '"'
        );
    }
}
