<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

/**
 * A player's progress on one trophy.
 */
final readonly class UserTrophy
{
    public function __construct(
        private int $id,
        private bool $earned,
        private string $progress,
        private ?string $earnedDate,
    ) {
    }

    #[\NoDiscard]
    public static function fromPayload(PsnPayload $trophy): self
    {
        return new self(
            $trophy->requiredInt('trophyId'),
            $trophy->requiredBool('earned'),
            $trophy->string('progress'),
            PsnDate::toSql($trophy->string('earnedDateTime')),
        );
    }

    public function id(): int
    {
        return $this->id;
    }

    public function earned(): bool
    {
        return $this->earned;
    }

    /**
     * Empty for trophies without a progress counter.
     */
    public function progress(): string
    {
        return $this->progress;
    }

    /**
     * @return string|null Null until the trophy is earned.
     */
    public function earnedDate(): ?string
    {
        return $this->earnedDate;
    }
}
