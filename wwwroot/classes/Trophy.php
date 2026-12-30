<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Game\Game;
use PSN100\Image\PsnImageType;

/**
 * What the pages show of a trophy.
 */
final readonly class Trophy
{
    /**
     * What fromRow() reads, from trophy t and trophy_meta tm.
     */
    public const string COLUMNS = 't.id AS trophy_id, t.type AS trophy_type, t.name AS trophy_name,'
        . ' t.detail AS trophy_detail, t.icon_url AS trophy_icon_url, t.progress_target_value, t.reward_name,'
        . ' t.reward_image_url, tm.rarity_percent, tm.in_game_rarity_percent, tm.status AS trophy_status';

    /**
     * @param ?int $progressTarget what to reach, for a trophy that is earned step by step
     */
    public function __construct(
        public Game $game,
        public int $id,
        public TrophyType $type,
        public string $name,
        public string $detail = '',
        public string $iconUrl = PsnImageType::NO_FILE,
        public float $rarityPercent = 0.0,
        public float $inGameRarityPercent = 0.0,
        public TrophyMetaStatus $status = TrophyMetaStatus::Obtainable,
        public ?int $progressTarget = null,
        public ?string $rewardName = null,
        public ?string $rewardImageUrl = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     * @param ?Game $game when the row doesn't have it
     */
    #[\NoDiscard]
    public static function fromRow(array $row, ?Game $game = null): self
    {
        return new self(
            $game ?? Game::fromRow($row),
            (int) $row['trophy_id'],
            TrophyType::fromMixed($row['trophy_type']),
            (string) $row['trophy_name'],
            (string) $row['trophy_detail'],
            (string) $row['trophy_icon_url'],
            (float) $row['rarity_percent'],
            (float) $row['in_game_rarity_percent'],
            TrophyMetaStatus::fromMixed($row['trophy_status']),
            $row['progress_target_value'] === null ? null : (int) $row['progress_target_value'],
            (string) $row['reward_name'] ?: null,
            (string) $row['reward_image_url'] ?: null,
        );
    }

    /**
     * @param ?string $playerOnlineId whose trophies the page shows
     */
    #[\NoDiscard]
    public function getPath(?string $playerOnlineId = null): string
    {
        return RouteName::Trophy->getPath(Slug::create($this->id, $this->name), $playerOnlineId);
    }

    #[\NoDiscard]
    public function getIconPath(): string
    {
        return PsnImageType::Trophy->getPath($this->iconUrl, $this->game->platform);
    }

    /**
     * Whether the trophy counts on the leaderboards.
     */
    public function isCounted(): bool
    {
        return $this->game->isCounted() && !$this->status->isUnobtainable();
    }

    /**
     * The percentage on a scale and what it is called there, as HTML.
     */
    #[\NoDiscard]
    public function renderRarity(RarityScale $scale): string
    {
        $percent = match ($scale) {
            RarityScale::Rarity => $this->rarityPercent,
            RarityScale::Difficulty => $this->inGameRarityPercent,
        };

        if ($this->status->isUnobtainable()) {
            return sprintf('<span>%.2F%%<br>Unobtainable</span>', $percent);
        }

        $name = $scale->getName($percent);

        return sprintf('<span class="%s">%.2F%%<br>%s</span>', $name->cssClass(), $percent, $name->label());
    }
}
