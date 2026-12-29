<?php

declare(strict_types=1);

namespace PSN100;

interface PlayerLeaderboardDataProvider
{
    public function countPlayers(PlayerLeaderboardFilter $filter): int;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPlayers(PlayerLeaderboardFilter $filter, Paginator $paginator): array;

    public function getPageSize(): int;
}
