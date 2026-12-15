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
                PlayerUrlBuilder::playerPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::GAMES)
            ),
            new PlayerNavigationLink(
                'Timeline',
                PlayerUrlBuilder::playerViewPath($this->onlineId, PlayerRouteView::Timeline),
                $this->isActive(PlayerNavigationSection::TIMELINE)
            ),
            new PlayerNavigationLink(
                'Log',
                PlayerUrlBuilder::playerViewPath($this->onlineId, PlayerRouteView::Log),
                $this->isActive(PlayerNavigationSection::LOG)
            ),
            new PlayerNavigationLink(
                'Trophy Advisor',
                PlayerUrlBuilder::playerViewPath($this->onlineId, PlayerRouteView::Advisor),
                $this->isActive(PlayerNavigationSection::TROPHY_ADVISOR)
            ),
            new PlayerNavigationLink(
                'Game Advisor',
                PlayerUrlBuilder::gameAdvisorPath($this->onlineId),
                $this->isActive(PlayerNavigationSection::GAME_ADVISOR)
            ),
            new PlayerNavigationLink(
                'Random Games',
                PlayerUrlBuilder::playerViewPath($this->onlineId, PlayerRouteView::Random),
                $this->isActive(PlayerNavigationSection::RANDOM)
            ),
        ];
    }

    private function isActive(PlayerNavigationSection $section): bool
    {
        return $this->activeSection === $section;
    }
}
