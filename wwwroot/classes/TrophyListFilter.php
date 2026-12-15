<?php

declare(strict_types=1);

namespace PSN100;

final readonly class TrophyListFilter
{
    private function __construct(
        private int $page,
    ) {
    }

    #[\NoDiscard]
    public static function fromPage(int $page): self
    {
        return new self(max($page, 1));
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromArray(array $queryParameters): self
    {
        $page = $queryParameters['page'] ?? 1;

        if (!is_numeric($page)) {
            $page = 1;
        }

        return self::fromPage((int) $page);
    }

    public function getPage(): int
    {
        return $this->page;
    }

    #[\NoDiscard]
    public function getOffset(int $limit): int
    {
        return ($this->page - 1) * $limit;
    }

    /**
     * @return array<string, int>
     */
    #[\NoDiscard]
    public function getFilterParameters(): array
    {
        return [];
    }

    /**
     * @return array<string, int>
     */
    #[\NoDiscard]
    public function toQueryParameters(): array
    {
        return $this->withPage($this->page);
    }

    /**
     * @return array<string, int>
     */
    #[\NoDiscard]
    public function withPage(int $page): array
    {
        $parameters = $this->getFilterParameters();
        $parameters['page'] = max($page, 1);

        return $parameters;
    }

    #[\NoDiscard]
    public function withPageNumber(int $page): self
    {
        return clone($this, ['page' => max($page, 1)]);
    }
}
