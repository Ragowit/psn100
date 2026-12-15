<?php

declare(strict_types=1);

namespace PSN100;

enum JsonResponseStatus: string
{
    case Ok = 'ok';
    case Error = 'error';
}
