<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class DeletePlayerConfirmation
{
    public function __construct(private string $accountId, private ?string $onlineId)
    {
    }

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    public function getOnlineId(): ?string
    {
        return $this->onlineId;
    }
}
