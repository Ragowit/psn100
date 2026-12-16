<?php

declare(strict_types=1);

namespace PSN100\Admin;

use DateTimeImmutable;
use PSN100\PlayerStatus;

/**
 * One row of player_queue as shown on the admin queue page.
 */
final readonly class PlayerQueueEntry
{
    public function __construct(
        private int $position,
        private string $onlineId,
        private DateTimeImmutable $requestTime,
        private string $ipAddress,
        private int $ipSubmissionCount,
        private ?string $accountId,
        private ?PlayerStatus $playerStatus,
        private ?int $scanningWorkerId,
    ) {
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getOnlineId(): string
    {
        return $this->onlineId;
    }

    public function getRequestTime(): DateTimeImmutable
    {
        return $this->requestTime;
    }

    public function getIpAddress(): string
    {
        return $this->ipAddress;
    }

    /**
     * Number of queue rows that share this entry's IP address.
     */
    public function getIpSubmissionCount(): int
    {
        return $this->ipSubmissionCount;
    }

    public function getAccountId(): ?string
    {
        return $this->accountId;
    }

    public function isKnownPlayer(): bool
    {
        return $this->accountId !== null;
    }

    public function getPlayerStatus(): ?PlayerStatus
    {
        return $this->playerStatus;
    }

    /**
     * Short label for the player's status, or null when the player is unknown.
     */
    public function getPlayerStatusLabel(): ?string
    {
        return match ($this->playerStatus) {
            null => null,
            PlayerStatus::NORMAL => 'Normal',
            PlayerStatus::FLAGGED => 'Cheater',
            PlayerStatus::PRIVATE_PROFILE => 'Private',
            PlayerStatus::INACTIVE => 'Inactive',
            PlayerStatus::UNAVAILABLE => 'Unavailable',
            PlayerStatus::NEW_PLAYER => 'New',
        };
    }

    public function getScanningWorkerId(): ?int
    {
        return $this->scanningWorkerId;
    }

    public function isBeingScanned(): bool
    {
        return $this->scanningWorkerId !== null;
    }
}
