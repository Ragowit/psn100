<?php

declare(strict_types=1);

namespace PSN100;

use DateTimeImmutable;

final readonly class PlayerTimelineEntry
{
    /**
     * @param string|null $groupId the add-on the entry stands for, or null for the game itself
     */
    private function __construct(
        private int $gameId,
        private string $name,
        private ?string $groupId,
        private string $groupName,
        private int $progress,
        private DateTimeImmutable $firstTrophyDate,
        private DateTimeImmutable $lastTrophyDate,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            gameId: (int) ($row['game_id'] ?? 0),
            name: (string) ($row['name'] ?? ''),
            groupId: isset($row['group_id']) ? (string) $row['group_id'] : null,
            groupName: (string) ($row['group_name'] ?? ''),
            progress: (int) ($row['progress'] ?? 0),
            firstTrophyDate: new DateTimeImmutable((string) $row['first_trophy']),
            lastTrophyDate: new DateTimeImmutable((string) $row['last_trophy']),
        );
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getGroupId(): ?string
    {
        return $this->groupId;
    }

    /**
     * The player's trophies in the game, or in the add-on.
     */
    public function getPath(string $playerOnlineId): string
    {
        $path = RouteName::Game->getPath(Slug::create($this->gameId, $this->name), $playerOnlineId);

        return $this->groupId === null ? $path : $path . '#' . rawurlencode($this->groupId);
    }

    /**
     * The game, or only the add-on: most bars are too narrow for both.
     */
    public function getLabel(): string
    {
        return $this->groupId === null ? $this->name : $this->groupName;
    }

    public function getFullName(): string
    {
        return $this->groupId === null ? $this->name : "{$this->name}: {$this->groupName}";
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function getFirstTrophyDate(): DateTimeImmutable
    {
        return $this->firstTrophyDate;
    }

    public function getLastTrophyDate(): DateTimeImmutable
    {
        return $this->lastTrophyDate;
    }

    #[\NoDiscard]
    public function getStatus(DateTimeImmutable $today): PlayerTimelineStatus
    {
        if ($this->progress >= 100) {
            return PlayerTimelineStatus::Completed;
        }

        $daysSince = (int) $this->lastTrophyDate->diff($today)->format('%r%a');
        if ($daysSince > 90) {
            return PlayerTimelineStatus::Stalled;
        }

        return PlayerTimelineStatus::Playing;
    }
}
