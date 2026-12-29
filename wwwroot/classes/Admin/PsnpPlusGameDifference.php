<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PsnpPlusGameDifference
{
    /**
     * @var int[]
     */
    private array $unobtainableOrders;

    /**
     * @var int[]
     */
    private array $unobtainableTrophyIds;

    /**
     * @var int[]
     */
    private array $obtainableOrders;

    /**
     * @var int[]
     */
    private array $obtainableTrophyIds;

    /**
     * @param int[] $unobtainableOrders
     * @param int[] $unobtainableTrophyIds
     * @param int[] $obtainableOrders
     * @param int[] $obtainableTrophyIds
     */
    public function __construct(
        private int $gameId,
        private string $gameName,
        array $unobtainableOrders,
        array $unobtainableTrophyIds,
        array $obtainableOrders,
        array $obtainableTrophyIds,
    ) {
        $this->unobtainableOrders = array_map(intval(...), $unobtainableOrders);
        $this->unobtainableTrophyIds = array_map(intval(...), $unobtainableTrophyIds);
        $this->obtainableOrders = array_map(intval(...), $obtainableOrders);
        $this->obtainableTrophyIds = array_map(intval(...), $obtainableTrophyIds);
    }

    public function getGameId(): int
    {
        return $this->gameId;
    }

    public function getGameName(): string
    {
        return $this->gameName;
    }

    public function hasUnobtainable(): bool
    {
        return $this->unobtainableOrders !== [];
    }

    public function getUnobtainableOrderList(): string
    {
        return $this->formatList($this->unobtainableOrders);
    }

    public function getUnobtainableTrophyIdQuery(): string
    {
        return $this->formatQuery($this->unobtainableTrophyIds);
    }

    public function hasObtainable(): bool
    {
        return $this->obtainableOrders !== [];
    }

    public function getObtainableOrderList(): string
    {
        return $this->formatList($this->obtainableOrders);
    }

    public function getObtainableTrophyIdQuery(): string
    {
        return $this->formatQuery($this->obtainableTrophyIds);
    }

    /**
     * @param int[] $values
     */
    private function formatList(array $values): string
    {
        return $values
            |> (fn (array $ids): array => array_map(strval(...), $ids))
            |> (fn (array $ids): string => implode(', ', $ids));
    }

    /**
     * @param int[] $values
     */
    private function formatQuery(array $values): string
    {
        return $values
            |> (fn (array $ids): array => array_map(strval(...), $ids))
            |> (fn (array $ids): string => implode(',', $ids));
    }
}
