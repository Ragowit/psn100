<?php

declare(strict_types=1);

namespace PSN100\Admin;

enum LogDeletionAction
{
    case Single;
    case Bulk;
}
