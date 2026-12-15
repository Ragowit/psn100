<?php

declare(strict_types=1);

namespace PSN100;

interface AboutPageDataProviderInterface
{
    public function getScanSummary(): AboutPageScanSummary;

    /**
     * @return list<AboutPagePlayer>
     */
    public function getScanLogPlayers(int $limit): array;
}
