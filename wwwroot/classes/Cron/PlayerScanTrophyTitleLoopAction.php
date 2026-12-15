<?php

declare(strict_types=1);

namespace PSN100\Cron;

enum PlayerScanTrophyTitleLoopAction: string
{
    case Continue = 'continue';
    case Proceed = 'proceed';
}
