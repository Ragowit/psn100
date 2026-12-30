<?php

declare(strict_types=1);

namespace PSN100\Merge;

use PSN100\Catalog\CatalogChange;
use PSN100\Catalog\CatalogUpdate;
use PSN100\TrophyMetaStatus;

/**
 * What has to be saved to copy a version of a game to the merged game.
 */
final readonly class GameCopyPlan
{
    /**
     * @param CatalogUpdate $update what is new or different in the merged game
     * @param array<int, int> $statuses the new statuses of its trophies that become obtainable or unobtainable, by
     *     order id
     * @param array<int, int> $connections every trophy of the version with its trophy in the merged game, by order id
     */
    public function __construct(
        public CatalogUpdate $update,
        public array $statuses,
        public array $connections,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->update->isEmpty() && $this->statuses === [];
    }

    /**
     * @return list<CatalogChange>
     */
    public function describe(): array
    {
        $changes = $this->update->describe();

        foreach ($this->statuses as $orderId => $status) {
            $previous = $this->update->isNewTrophy($orderId)
                ? null
                : (int) $this->update->stored->trophies[$orderId]['status'];
            $changes[] = new CatalogChange(
                $this->update->describeTrophy($orderId),
                'Status',
                $previous === null ? null : TrophyMetaStatus::from($previous)->name,
                TrophyMetaStatus::from($status)->name
            );
        }

        return $changes;
    }

    /**
     * @return list<int> The ids of the trophies that are worth something else now, so that their players get new
     *     totals. The new trophies are not among them.
     */
    public function findRevaluedTrophyIds(): array
    {
        $trophies = array_intersect_key($this->update->stored->trophies, $this->statuses);

        return array_values(array_unique([
            ...$this->update->findTrophyIdsOfAnotherType(),
            ...array_map(intval(...), array_column($trophies, 'id')),
        ]));
    }
}
