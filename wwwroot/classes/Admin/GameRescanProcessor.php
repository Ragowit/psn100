<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyHistoryRecorder;

final readonly class GameRescanProcessor
{
    public function __construct(private GameRescanRequestHandler $requestHandler)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $trophyCalculator = new TrophyCalculator($database);
        $historyRecorder = new TrophyHistoryRecorder($database, new Psn100Logger($database));
        $gameRescanService = new GameRescanService($database, $trophyCalculator, $historyRecorder);
        $requestHandler = new GameRescanRequestHandler($gameRescanService);

        return new self($requestHandler);
    }

    /**
     * @param array<string, mixed> $postData
     * @param array<string, mixed> $serverData
     */
    public function processRequest(array $postData, array $serverData): void
    {
        $this->requestHandler->handleRequest($postData, $serverData);
    }
}
