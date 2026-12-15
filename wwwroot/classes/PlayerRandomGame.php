<?php

declare(strict_types=1);

require_once __DIR__ . '/CommaSeparatedValues.php';
require_once __DIR__ . '/Platform.php';

final readonly class PlayerRandomGame
{
    private function __construct(
        private int $id,
        private string $name,
        private string $iconUrl,
        private string $platform,
        private int $owners,
        private string $difficulty,
        private int $platinum,
        private int $gold,
        private int $silver,
        private int $bronze,
        private int $rarityPoints,
        private int $inGameRarityPoints,
        private ?string $progress,
        private Utility $utility,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    #[\NoDiscard]
    public static function fromArray(array $data, Utility $utility): self
    {
        return new self(
            id: (int) ($data['id'] ?? 0),
            name: (string) ($data['name'] ?? ''),
            iconUrl: (string) ($data['icon_url'] ?? ''),
            platform: (string) ($data['platform'] ?? ''),
            owners: (int) ($data['owners'] ?? 0),
            difficulty: (string) ($data['difficulty'] ?? '0'),
            platinum: (int) ($data['platinum'] ?? 0),
            gold: (int) ($data['gold'] ?? 0),
            silver: (int) ($data['silver'] ?? 0),
            bronze: (int) ($data['bronze'] ?? 0),
            rarityPoints: (int) ($data['rarity_points'] ?? 0),
            inGameRarityPoints: (int) ($data['in_game_rarity_points'] ?? 0),
            progress: array_key_exists('progress', $data) ? (string) $data['progress'] : null,
            utility: $utility,
        );
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getOwners(): int
    {
        return $this->owners;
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

    public function getProgress(): ?string
    {
        return $this->progress;
    }

    /**
     * @return list<string>
     */
    public function getPlatforms(): array
    {
        return CommaSeparatedValues::parseTrimmed($this->platform);
    }

    public function getIconUrl(): string
    {
        if ($this->iconUrl === '.png') {
            return Platform::usesPlayStation5Assets($this->platform)
                ? '../missing-ps5-game-and-trophy.png'
                : '../missing-ps4-game.png';
        }

        return $this->iconUrl;
    }

    public function getGameLink(string $playerOnlineId): string
    {
        $slug = $this->id . '-' . $this->utility->slugify($this->name);

        if ($playerOnlineId === '') {
            return $slug;
        }

        return $slug . '/' . rawurlencode($playerOnlineId);
    }
}
