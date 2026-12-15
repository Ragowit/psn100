<?php

declare(strict_types=1);

namespace PSN100\Routing;

use PSN100\RouteResult;

final readonly class SimpleRouteHandler implements RouteHandlerInterface
{
    public function __construct(
        private string $includeFile,
        private string $redirectPath,
    ) {
    }

    /**
     * @param list<string> $segments
     */
    #[\Override]
    public function handle(array $segments): RouteResult
    {
        if ($this->hasAdditionalSegments($segments)) {
            return RouteResult::redirect($this->redirectPath);
        }

        return RouteResult::include($this->includeFile);
    }

    /**
     * @param list<string> $segments
     */
    private function hasAdditionalSegments(array $segments): bool
    {
        return array_any(
            $segments,
            static fn (string $segment): bool => $segment !== ''
        );
    }
}
