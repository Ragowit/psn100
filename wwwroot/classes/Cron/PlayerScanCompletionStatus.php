<?php

declare(strict_types=1);

namespace PSN100\Cron;

enum PlayerScanCompletionStatus: string
{
    case Completed = 'completed';
    case ContinueScan = 'continue_scan';
}
