<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * One value that the game list can be filtered on, with the number of trophy lists that have it.
 */
final readonly class IgdbFilterOption implements \JsonSerializable
{
    public function __construct(
        public int $id,
        public string $name,
        public int $titleCount,
    ) {
    }

    /**
     * @return array{id: int, name: string, count: int}
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'count' => $this->titleCount];
    }
}
