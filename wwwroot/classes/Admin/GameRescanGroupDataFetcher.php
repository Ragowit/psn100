<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PlayStation\PsnClient;

interface GameRescanGroupDataFetcher
{
    /**
     * @return array<int, array{group: PsnTrophyGroupApiAdapter, trophies: array<int, PsnTrophyApiAdapter>}>
     */
    public function fetchGroupData(PsnClient $client, string $npCommunicationId): array;
}
