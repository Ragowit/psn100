<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum WorkerAction: string
{
    case UpdateNpsso = 'update_npsso';
    case UpdateRefreshToken = 'update_refresh_token';
    case RestartWorker = 'restart_worker';
    case RestartAllWorkers = 'restart_all_workers';
}
