<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class IgdbGameInfoGroup
{
    /**
     * @param list<IgdbGameInfoValue> $entries in IGDB's order
     */
    public function __construct(
        public IgdbRelation $relation,
        public string $label,
        public array $entries,
    ) {
    }

    /**
     * @return list<string>
     */
    #[\NoDiscard]
    public function values(): array
    {
        return array_map(static fn(IgdbGameInfoValue $entry): string => $entry->name, $this->entries);
    }

    /**
     * @return list<int>
     */
    #[\NoDiscard]
    public function ids(): array
    {
        return array_map(static fn(IgdbGameInfoValue $entry): int => $entry->id, $this->entries);
    }
}
