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

        return new self($country, $avatar, RequestParameter::toPage($queryParameters['page'] ?? null));
    }

    public function getPage(): int
    {
        return $this->page;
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
