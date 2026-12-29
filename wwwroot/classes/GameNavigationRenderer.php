<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The links between the pages of a game. They wrap when the screen is too narrow for all of them.
 */
final readonly class GameNavigationRenderer
{
    private const array LABELS = [
        RouteName::Game->value => 'Trophies',
        RouteName::GameLeaderboard->value => 'Leaderboard',
        RouteName::GameRecentPlayers->value => 'Recent Players',
        RouteName::GameHistory->value => 'History',
    ];

    #[\NoDiscard]
    public function render(RouteName $currentPage, string $gameSlug, ?string $playerOnlineId): string
    {
        $game = $gameSlug . ($playerOnlineId === null ? '' : '/' . rawurlencode($playerOnlineId));
        $links = '';

        foreach (self::LABELS as $page => $label) {
            $links .= sprintf(
                '<a class="btn %s" href="%s">%s</a>',
                $page === $currentPage->value ? 'btn-primary active' : 'btn-outline-primary',
                Html::escape("/{$page}/{$game}"),
                Html::escape($label)
            );
        }

        return '<div class="btn-group flex-wrap">' . $links . '</div>';
    }
}
