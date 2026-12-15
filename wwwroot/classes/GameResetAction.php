<?php

declare(strict_types=1);

namespace PSN100;

enum GameResetAction: int
{
    case RESET = 0;
    case DELETE = 1;
}
