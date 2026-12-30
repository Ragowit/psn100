<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

final readonly class TrophySummary
{
    public function __construct(
        private int $level,
        private int $bronze,
        private int $silver,
        private int $gold,
        private int $platinum,
    ) {
    }

    #[\NoDiscard]
    public static function fromPayload(PsnPayload $payload): self
    {
        $earned = $payload->requiredObject('earnedTrophies');

        return new self(
            $payload->requiredInt('trophyLevel'),
            $earned->requiredInt('bronze'),
            $earned->requiredInt('silver'),
            $earned->requiredInt('gold'),
            $earned->requiredInt('platinum'),
        );
    }

    public function total(): int
    {
        return $this->bronze + $this->silver + $this->gold + $this->platinum;
    }

    public function level(): int
    {
        return $this->level;
    }

    public function bronze(): int
    {
        return $this->bronze;
    }

    public function silver(): int
    {
        return $this->silver;
    }

    public function gold(): int
    {
        return $this->gold;
    }

    public function platinum(): int
    {
        return $this->platinum;
    }
}
