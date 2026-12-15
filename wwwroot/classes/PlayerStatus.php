<?php

declare(strict_types=1);

namespace PSN100;

enum PlayerStatus: int
{
    case NORMAL = 0;
    case FLAGGED = 1;
    case PRIVATE_PROFILE = 3;
    case INACTIVE = 4;
    case UNAVAILABLE = 5;
    case NEW_PLAYER = 99;

    #[\NoDiscard]
    public static function fromValue(int $status): self
    {
        return self::tryFrom($status) ?? self::NORMAL;
    }

    public function isFlagged(): bool
    {
        return $this === self::FLAGGED;
    }

    public function isPrivateProfile(): bool
    {
        return $this === self::PRIVATE_PROFILE;
    }

    public function isRestricted(): bool
    {
        return $this->isFlagged() || $this->isPrivateProfile();
    }

    public function label(): ?string
    {
        return match ($this) {
            self::FLAGGED => 'Cheater',
            self::PRIVATE_PROFILE => 'Private',
            self::INACTIVE => 'Inactive',
            self::NORMAL,
            self::UNAVAILABLE,
            self::NEW_PLAYER => null,
        };
    }
}
