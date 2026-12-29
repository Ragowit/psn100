<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PSN100\Html;

/**
 * A player's place on a leaderboard, among everyone or among the players of the same country.
 */
final readonly class PlayerRank
{
    /**
     * @param string|null $country null for the rank among everyone
     */
    public function __construct(
        private Leaderboard $leaderboard,
        private string $onlineId,
        private ?string $country,
        private int $rank,
        private int $rankLastWeek,
    ) {
    }

    /**
     * The HTML with the rank as a link to the leaderboard, and how it has changed since last week.
     */
    #[\NoDiscard]
    public function render(): string
    {
        $change = RankChange::fromRanks($this->rank, $this->rankLastWeek);
        $color = $change->getColor();

        return sprintf(
            '<a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover" href="%s">%d</a>'
                . ' <span class="fs-6"%s>(%s)</span>',
            Html::escape($this->getUrl()),
            $this->rank,
            $color === null ? '' : " style=\"color: {$color};\"",
            $change->getText()
        );
    }

    /**
     * The page of the leaderboard that lists the player.
     */
    public function getUrl(): string
    {
        $query = http_build_query(
            [
                'country' => $this->country,
                'page' => (int) ceil($this->rank / LeaderboardService::PAGE_SIZE),
                'player' => $this->onlineId,
            ],
            encoding_type: PHP_QUERY_RFC3986
        );

        return $this->leaderboard->getPath() . '?' . $query . '#' . rawurlencode($this->onlineId);
    }
}
