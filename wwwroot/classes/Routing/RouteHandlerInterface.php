<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\RouteResult;

interface RouteHandlerInterface
{
    /**
     * @param list<string> $segments
     */
    public function handle(array $segments): RouteResult;
}
