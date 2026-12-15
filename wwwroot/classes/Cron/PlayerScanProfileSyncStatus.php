<?php

declare(strict_types=1);

namespace PSN100\Cron;

enum PlayerScanProfileSyncStatus: string
{
    case Success = 'success';
    case SkipPlayer = 'skip_player';
}
