<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class TrophyStatusPageResult
{
    public function __construct(
        private string $trophyInput,
        private string $statusInput,
        private ?string $message,
    ) {
    }

    public function getTrophyInput(): string
    {
        return $this->trophyInput;
    }

    public function getStatusInput(): string
    {
        return $this->statusInput;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function hasMessage(): bool
    {
        return $this->message !== null;
    }
}
