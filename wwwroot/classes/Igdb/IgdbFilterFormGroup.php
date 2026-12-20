<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * One relation (genres, developers and so on) in the IGDB filter form on /game.
 */
final readonly class IgdbFilterFormGroup
{
    /**
     * @param list<IgdbFilterOption> $options values to show, the selected ones included
     * @param list<int> $selectedIds
     */
    public function __construct(
        public IgdbRelation $relation,
        public array $options,
        public array $selectedIds,
        public bool $exact,
    ) {
    }

    public function isSelected(IgdbFilterOption $option): bool
    {
        return in_array($option->id, $this->selectedIds, true);
    }

    public function isSearchable(): bool
    {
        return !$this->relation->hasShortValueList();
    }

    public function label(): string
    {
        return $this->relation->displayLabel();
    }

    /**
     * Form field name, e.g. "genre[]".
     */
    public function fieldName(): string
    {
        return $this->relation->queryKey() . '[]';
    }
}
