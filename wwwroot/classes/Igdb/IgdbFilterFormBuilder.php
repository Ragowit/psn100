<?php

declare(strict_types=1);

namespace PSN100\Igdb;

/**
 * Builds the IGDB filter form on /game from the current filter. Relations with a short value
 * list show every value; the others show the selected values and are searched for the rest.
 */
final readonly class IgdbFilterFormBuilder
{
    public function __construct(private IgdbFilterOptionRepository $repository)
    {
    }

    /**
     * @return list<IgdbFilterFormGroup> in the order of IgdbRelation::displayLabels()
     */
    #[\NoDiscard]
    public function build(IgdbGameListFilter $filter): array
    {
        $idsByRelation = $filter->getIdsByRelation();
        $groups = [];
        foreach (array_keys(IgdbRelation::displayLabels()) as $relationValue) {
            $relation = IgdbRelation::from($relationValue);
            $selectedIds = $idsByRelation[$relationValue] ?? [];
            $options = $relation->hasShortValueList() ? $this->repository->findAll($relation) : [];

            $listedIds = array_map(static fn(IgdbFilterOption $option): int => $option->id, $options);
            $unlistedIds = array_values(array_diff($selectedIds, $listedIds));
            if ($unlistedIds !== []) {
                $options = [...$this->repository->findByIds($relation, $unlistedIds), ...$options];
            }

            $groups[] = new IgdbFilterFormGroup($relation, $options, $selectedIds, $filter->isExact($relation));
        }

        return $groups;
    }
}
