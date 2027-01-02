<?php

declare(strict_types=1);

namespace PSN100\History;

use DateTimeImmutable;

/**
 * A version of a game's trophy data, with what differs from the version before.
 */
final readonly class HistoryVersion
{
    /**
     * @param list<HistoryGroup> $groups the new and changed ones
     * @param list<HistoryTrophy> $trophies the new and changed ones
     */
    public function __construct(
        public DateTimeImmutable $discoveredAt,
        public HistoryValue $setVersion,
        public HistoryValue $detail,
        public HistoryValue $icon,
        public array $groups = [],
        public array $trophies = [],
    ) {
    }

    public function isChanged(): bool
    {
        return $this->setVersion->isChanged()
            || $this->detail->isChanged()
            || $this->icon->isChanged()
            || $this->groups !== []
            || $this->trophies !== [];
    }
}
