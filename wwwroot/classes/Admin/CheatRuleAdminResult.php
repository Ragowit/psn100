<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Outcome of an action on admin/cheat-rules.php. Messages are plain text.
 */
final readonly class CheatRuleAdminResult
{
    /**
     * @param list<string> $players
     */
    private function __construct(
        public ?string $successMessage,
        public ?string $errorMessage,
        public array $players = [],
    ) {
    }

    /**
     * @param list<string> $players
     */
    public static function success(string $message, array $players = []): self
    {
        return new self($message, null, $players);
    }

    public static function error(string $message): self
    {
        return new self(null, $message);
    }

    public static function empty(): self
    {
        return new self(null, null);
    }
}
