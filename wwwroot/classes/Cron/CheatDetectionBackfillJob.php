<?php

declare(strict_types=1);

require_once __DIR__ . '/CronJobInterface.php';
require_once __DIR__ . '/../CheatDetection/CheatFlagService.php';
require_once __DIR__ . '/../Psn100Logger.php';

/**
 * One-time setup for automatic cheat detection: applies every active rule to all
 * players (storing findings and flagging auto matches), then marks flagged
 * players that no rule explains as manually flagged.
 */
final readonly class CheatDetectionBackfillJob implements CronJobInterface
{
    private CheatFlagService $flagService;

    public function __construct(PDO $database, ?CheatFlagService $flagService = null)
    {
        $this->flagService = $flagService ?? new CheatFlagService($database, new Psn100Logger($database));
    }

    public function run(): void
    {
        $result = $this->flagService->backfill();

        printf(
            "Flagged %d player(s)%s\nMarked %d flagged player(s) as manual.\n",
            count($result['flagged']),
            $result['flagged'] === [] ? '.' : ': ' . implode(', ', $result['flagged']),
            $result['manual']
        );
    }
}
