<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The links between the pages of a player. They wrap when the screen is too narrow for all of them.
 */
final readonly class PlayerNavigationRenderer
{
    private const array PAGES = [
        'Games' => PlayerPage::Games,
        'Timeline' => PlayerPage::Timeline,
        'Log' => PlayerPage::Log,
        'Trophy Advisor' => PlayerPage::TrophyAdvisor,
        'Game Advisor' => null,
        'Random Games' => PlayerPage::RandomGames,
    ];

    #[\NoDiscard]
    public function render(PlayerPage $currentPage, string $onlineId): string
    {
        $links = '';

        foreach (self::PAGES as $label => $page) {
            $links .= sprintf(
                '<a class="btn %s d-flex align-items-center justify-content-center" href="%s"%s>%s</a>',
                $page === $currentPage ? 'btn-primary active' : 'btn-outline-primary',
                Html::escape($page?->getPath($onlineId) ?? $this->getGameAdvisorPath($onlineId)),
                $page === $currentPage ? ' aria-current="page"' : '',
                $label
            );
        }

        return '<div class="btn-group d-flex flex-wrap flex-lg-nowrap align-items-stretch">' . $links . '</div>';
    }

    /**
     * The games that most players complete, without the ones that the player already has.
     */
    private function getGameAdvisorPath(string $onlineId): string
    {
        return RouteName::Game->getPath() . '?' . http_build_query([
            'sort' => GameListSort::Completion->value,
            'filter' => 'true',
            'player' => $onlineId,
        ], encoding_type: PHP_QUERY_RFC3986);
    }
}
