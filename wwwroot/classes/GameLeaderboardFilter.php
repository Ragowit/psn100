<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameLeaderboardFilter extends GamePlayerFilter
{
    private function __construct(
        ?string $country,
        ?string $avatar,
        private int $page,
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

        $pageValue = $queryParameters['page'] ?? 1;
        $page = is_numeric($pageValue) ? (int) $pageValue : 1;

        return new self($country, $avatar, max($page, 1));
    }

    public function getPage(): int
    {
        return $this->page;
    }

    #[\NoDiscard]
    public function withPageNumber(int $page): self
    {
        return clone($this, ['page' => max($page, 1)]);
    }

    #[\NoDiscard]
    public function getOffset(int $limit): int
    {
        return ($this->page - 1) * $limit;
    }

    /**
     * @return array<string, int|string>
     */
    #[\Override]
    #[\NoDiscard]
    public function toQueryParameters(): array
    {
        $parameters = parent::getFilterParameters();
        $parameters['page'] = $this->page;

        return $parameters;
    }

    /**
     * @return array<string, int|string>
     */
    #[\NoDiscard]
    public function withPage(int $page): array
    {
        $parameters = parent::getFilterParameters();
        $parameters['page'] = max($page, 1);

        return $parameters;
    }
}
