<?php

declare(strict_types=1);

namespace PSN100;

use RuntimeException;

final class TrophyPlayerNotFoundException extends RuntimeException
{
    public function __construct(
        private readonly string $trophyId,
        private readonly string $trophyName,
    ) {
        parent::__construct('Player not found for trophy.');
    }

    public function getTrophyId(): string
    {
        return $this->trophyId;
    }

    public function getTrophyName(): string
    {
        return $this->trophyName;
    }
}
