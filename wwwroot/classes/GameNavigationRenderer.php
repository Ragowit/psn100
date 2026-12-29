<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The links between the pages of a game. They wrap when the screen is too narrow for all of them.
 */
final readonly class GameNavigationRenderer
{
    private const array PAGES = [
        'Trophies' => RouteName::Game,
        'Leaderboard' => RouteName::GameLeaderboard,
        'Recent Players' => RouteName::GameRecentPlayers,
        'History' => RouteName::GameHistory,
    ];

    #[\NoDiscard]
    public function render(RouteName $currentPage, string $gameSlug, ?string $playerOnlineId): string
    {
        $links = '';

        foreach (self::PAGES as $label => $page) {
            $links .= sprintf(
                '<a class="btn %s" href="%s">%s</a>',
                $page === $currentPage ? 'btn-primary active' : 'btn-outline-primary',
                Html::escape($page->getPath($gameSlug, $playerOnlineId)),
                $label
            );
        }

        return '<div class="btn-group flex-wrap">' . $links . '</div>';
    }
}
