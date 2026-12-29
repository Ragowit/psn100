<?php

declare(strict_types=1);

namespace PSN100;

final readonly class PlayerLeaderboardFilter extends GamePlayerFilter
{
    private function __construct(
        ?string $country,
        ?string $avatar,
        private int $page,
    ) {
        parent::__construct($country, $avatar);
    }

    #[\NoDiscard]
    public static function create(?string $country, ?string $avatar, int $page): self
    {
        return new self($country, $avatar, max($page, 1));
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
        $page = RequestParameter::toPage($queryParameters['page'] ?? null);

        return new self($country, $avatar, $page);
    }

    public function getPage(): int
    {
        return $this->page;
    }
}
