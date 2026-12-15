<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class CommandExecutionResult
{
    public function __construct(
        private int $exitCode,
        private string $output,
    ) {
    }

    #[\NoDiscard]
    public function isSuccessful(): bool
    {
        return $this->exitCode === 0;
    }

    #[\NoDiscard]
    public function getExitCode(): int
    {
        return $this->exitCode;
    }

    #[\NoDiscard]
    public function getOutput(): string
    {
        return $this->output;
    }
}
