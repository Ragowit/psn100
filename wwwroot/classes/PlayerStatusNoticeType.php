<?php

declare(strict_types=1);

namespace PSN100;

enum PlayerStatusNoticeType: string
{
    case Flagged = 'flagged';
    case Private = 'private';
}
