<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class IgdbHttpResponse
{
    public function __construct(
        public int $statusCode,
        public string $body,
    ) {
    }
}
