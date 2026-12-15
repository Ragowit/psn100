<?php

declare(strict_types=1);

namespace PSN100\Routing;

use RouteResult;

require_once __DIR__ . '/../RouteResult.php';

interface RouteHandlerInterface
{
    /**
     * @param list<string> $segments
     */
    public function handle(array $segments): RouteResult;
}
