<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameRecentPlayersFilter extends GamePlayerFilter
{
    private function __construct(
        ?string $country,
        ?string $avatar,
        private GameRecentPlayersView $view,
    ) {
        parent::__construct($country, $avatar);
    }

    #[\NoDiscard]
    public static function create(?string $country, ?string $avatar, GameRecentPlayersView $view): self
    {
        return new self($country, $avatar, $view);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\Override]
    #[\NoDiscard]
    public static function fromArray(array $queryParameters): self
    {
        $baseFilter = parent::fromArray($queryParameters);

        return new self(
            $baseFilter->getCountry(),
            $baseFilter->getAvatar(),
            GameRecentPlayersView::fromMixed($queryParameters['show'] ?? null)
        );
    }

    public function getView(): GameRecentPlayersView
    {
        return $this->view;
    }

    public function isView(GameRecentPlayersView $view): bool
    {
        return $this->view === $view;
    }

    /**
     * Country and avatar filters, plus the view when it is not the default, so filter links keep it.
     *
     * @return array<string, string>
     */
    #[\Override]
    #[\NoDiscard]
    public function getFilterParameters(): array
    {
        $parameters = parent::getFilterParameters();

        if ($this->view !== GameRecentPlayersView::All) {
            $parameters['show'] = $this->view->value;
        }

        return $parameters;
    }

    /**
     * Query parameters for the same filters shown in another view.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function withView(GameRecentPlayersView $view): array
    {
        return self::create($this->getCountry(), $this->getAvatar(), $view)->getFilterParameters();
    }
}
