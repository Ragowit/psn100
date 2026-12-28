<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PlayStation\PsnTrophyClient;

interface GameRescanGroupDataFetcher
{
    /**
     * @return array<int, array{group: PsnTrophyGroupApiAdapter, trophies: array<int, PsnTrophyApiAdapter>}>
     */
    public function fetchGroupData(PsnTrophyClient $client, string $npCommunicationId): array;
}
