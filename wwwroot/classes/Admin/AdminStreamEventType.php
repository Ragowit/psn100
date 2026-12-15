<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum AdminStreamEventType: string
{
    case Progress = 'progress';
    case Log = 'log';
    case Complete = 'complete';
    case Error = 'error';
}
