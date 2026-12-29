<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerNavigation
{
    private function __construct(
        private string $onlineId,
        private ?PlayerNavigationSection $activeSection,
    ) {
    }

    #[\NoDiscard]
    public static function forSection(string $onlineId, ?PlayerNavigationSection $activeSection = null): self
    {
        return new self($onlineId, $activeSection);
    }

    /**
     * @return PlayerNavigationLink[]
     */
    public function getLinks(): array
    {
        return [
            new PlayerNavigationLink(
                'Games',
                RouteName::Player->getPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::GAMES)
            ),
            new PlayerNavigationLink(
                'Timeline',
                PlayerRouteView::Timeline->getPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::TIMELINE)
            ),
            new PlayerNavigationLink(
                'Log',
                PlayerRouteView::Log->getPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::LOG)
            ),
            new PlayerNavigationLink(
                'Trophy Advisor',
                PlayerRouteView::Advisor->getPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::TROPHY_ADVISOR)
            ),
            new PlayerNavigationLink(
                'Game Advisor',
                $this->getGameAdvisorPath(),
                $this->isActive(PlayerNavigationSection::GAME_ADVISOR)
            ),
            new PlayerNavigationLink(
                'Random Games',
                PlayerRouteView::Random->getPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::RANDOM)
            ),
        ];
    }

    /**
     * The games that most players complete, without the ones that the player already has.
     */
    private function getGameAdvisorPath(): string
    {
        return RouteName::Game->getPath() . '?' . http_build_query([
            'sort' => GameListSort::Completion->value,
            'filter' => 'true',
            'player' => $this->onlineId,
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    private function isActive(PlayerNavigationSection $section): bool
    {
        return $this->activeSection === $section;
    }
}
