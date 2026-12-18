<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameLeaderboardFilter extends GamePlayerFilter
{
    private function __construct(
        ?string $country,
        ?string $avatar,
        private int $page,
        private GameLeaderboardSort $sort = GameLeaderboardSort::Progress,
    ) {
        parent::__construct($country, $avatar);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\Override]
    #[\NoDiscard]
    public static function fromArray(array $queryParameters): self
    {
        $baseFilter = parent::fromArray($queryParameters);
        $country = $baseFilter->getCountry();
        $avatar = $baseFilter->getAvatar();

        return new self(
            $country,
            $avatar,
            RequestParameter::toPage($queryParameters['page'] ?? null),
            GameLeaderboardSort::fromMixed($queryParameters['sort'] ?? null)
        );
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getSort(): GameLeaderboardSort
    {
        return $this->sort;
    }

    public function isSort(GameLeaderboardSort $sort): bool
    {
        return $this->sort === $sort;
    }

    #[\NoDiscard]
    public function withPageNumber(int $page): self
    {
        return clone($this, ['page' => RequestParameter::clampPage($page)]);
    }

    #[\NoDiscard]
    public function getOffset(int $limit): int
    {
        return ($this->page - 1) * $limit;
    }

    /**
     * Country and avatar filters, plus the sort when it is not the default, so filter links keep it.
     *
     * @return array<string, string>
     */
    #[\Override]
    #[\NoDiscard]
    public function getFilterParameters(): array
    {
        $parameters = parent::getFilterParameters();

        if ($this->sort !== GameLeaderboardSort::Progress) {
            $parameters['sort'] = $this->sort->value;
        }

        return $parameters;
    }

    /**
     * @return array<string, int|string>
     */
    #[\Override]
    #[\NoDiscard]
    public function toQueryParameters(): array
    {
        $parameters = $this->getFilterParameters();
        $parameters['page'] = $this->page;

        return $parameters;
    }

    /**
     * @return array<string, int|string>
     */
    #[\NoDiscard]
    public function withPage(int $page): array
    {
        $parameters = $this->getFilterParameters();
        $parameters['page'] = max($page, 1);

        return $parameters;
    }

    /**
     * Query parameters for the same filters ranked another way, from the first page.
     *
     * @return array<string, string>
     */
    #[\NoDiscard]
    public function withSort(GameLeaderboardSort $sort): array
    {
        return new self($this->getCountry(), $this->getAvatar(), 1, $sort)->getFilterParameters();
    }
}
