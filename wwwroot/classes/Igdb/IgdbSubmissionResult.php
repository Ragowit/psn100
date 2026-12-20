<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class IgdbSubmissionResult
{
    private function __construct(
        public bool $success,
        public string $message,
    ) {
    }

    #[\NoDiscard]
    public static function success(string $message): self
    {
        return new self(true, $message);
    }

    #[\NoDiscard]
    public static function error(string $message): self
    {
        return new self(false, $message);
    }
}
