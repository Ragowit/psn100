<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameListItem
{
    private const int COMPLETION_PERCENTAGE = 100;
    private const string MISSING_PS5_ICON = '../missing-ps5-game-and-trophy.png';
    private const string MISSING_PS4_ICON = '../missing-ps4-game.png';

    private function __construct(
        private int $id,
        private string $name,
        private GameAvailabilityStatus $status,
        private string $iconUrl,
        private string $platformValue,
        private int $owners,
        private int $rarityPoints,
        private int $inGameRarityPoints,
        private string $difficulty,
        private int $platinum,
        private int $gold,
        private int $silver,
        private int $bronze,
        private int $progress,
        private ?string $firstReleaseDate,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromArray(array $row): self
    {
        return new self(
            (int) ($row['id'] ?? 0),
            (string) ($row['name'] ?? ''),
            GameAvailabilityStatus::fromInt((int) ($row['status'] ?? GameAvailabilityStatus::NORMAL->value)),
            (string) ($row['icon_url'] ?? ''),
            (string) ($row['platform'] ?? ''),
            (int) ($row['owners'] ?? 0),
            (int) ($row['rarity_points'] ?? 0),
            (int) ($row['in_game_rarity_points'] ?? 0),
            (string) ($row['difficulty'] ?? '0'),
            (int) ($row['platinum'] ?? 0),
            (int) ($row['gold'] ?? 0),
            (int) ($row['silver'] ?? 0),
            (int) ($row['bronze'] ?? 0),
            (int) ($row['progress'] ?? 0),
            self::parseReleaseDate($row['first_release_date'] ?? null)
        );
    }

    /**
     * IGDB's first release date (Y-m-d), when the list is linked and IGDB has one.
     */
    public function getFirstReleaseDate(): ?string
    {
        return $this->firstReleaseDate;
    }

    private static function parseReleaseDate(mixed $value): ?string
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
            return null;
        }

        return substr($value, 0, 10);
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getCardBackgroundClass(): string
    {
        if ($this->isCompleted()) {
            return 'bg-success-subtle';
        }

        if ($this->status->isUnavailable()) {
            return 'bg-warning-subtle';
        }

        return 'bg-body-tertiary';
    }

    public function getRelativeUrl(Utility $utility, ?string $playerName): string
    {
        $slug = $utility->slugify($this->name);
        $url = $this->id . '-' . $slug;

        if ($playerName !== null && $playerName !== '') {
            $url .= '/' . $playerName;
        }

        return $url;
    }

    public function getIconPath(): string
    {
        if ($this->iconUrl === '.png' || $this->iconUrl === '') {
            return $this->isPlayStation5Title() ? self::MISSING_PS5_ICON : self::MISSING_PS4_ICON;
        }

        return $this->iconUrl;
    }

    /**
     * @return string[]
     */
    public function getPlatforms(): array
    {
        return CommaSeparatedValues::parseTrimmed($this->platformValue);
    }

    public function getOwners(): int
    {
        return $this->owners;
    }

    public function getOwnersLabel(): string
    {
        return $this->owners === 1 ? 'owner' : 'owners';
    }

    public function getDifficulty(): string
    {
        return $this->difficulty;
    }

    public function getPlatinum(): int
    {
        return $this->platinum;
    }

    public function getGold(): int
    {
        return $this->gold;
    }

    public function getSilver(): int
    {
        return $this->silver;
    }

    public function getBronze(): int
    {
        return $this->bronze;
    }

    public function getRarityPoints(): int
    {
        return $this->rarityPoints;
    }

    public function getInGameRarityPoints(): int
    {
        return $this->inGameRarityPoints;
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function isCompleted(): bool
    {
        return $this->progress >= self::COMPLETION_PERCENTAGE;
    }

    public function shouldShowRarityPoints(): bool
    {
        return $this->status === GameAvailabilityStatus::NORMAL;
    }

    public function getStatusBadge(): ?GameStatusBadge
    {
        $label = $this->status->badgeLabel();
        $message = $this->status->warningMessage();

        if ($label === null || $message === null) {
            return null;
        }

        return new GameStatusBadge($label, $message);
    }

    private function isPlayStation5Title(): bool
    {
        return Platform::usesPlayStation5Assets($this->platformValue);
    }
}
