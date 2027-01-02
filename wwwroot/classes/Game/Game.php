<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\CommaSeparatedValues;
use PSN100\GameAvailabilityStatus;
use PSN100\Html;
use PSN100\Image\PsnImageType;
use PSN100\Platform;
use PSN100\RouteName;
use PSN100\Slug;

/**
 * What the pages show of any game: its name, picture, platforms, status and region.
 */
readonly class Game
{
    /**
     * What fromRow() reads, from trophy_title tt and trophy_title_meta ttm.
     */
    public const string COLUMNS = 'tt.id AS game_id, tt.name AS game_name, tt.icon_url AS game_icon_url,'
        . ' tt.platform AS game_platform, ttm.status AS game_status, ttm.region AS game_region';

    public function __construct(
        public int $id,
        public string $name,
        public string $iconUrl = PsnImageType::NO_FILE,
        public string $platform = '',
        public GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
        public ?string $region = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['game_id'],
            (string) $row['game_name'],
            (string) $row['game_icon_url'],
            (string) $row['game_platform'],
            GameAvailabilityStatus::fromInt((int) $row['game_status']),
            (string) $row['game_region'] ?: null,
        );
    }

    #[\NoDiscard]
    public function getSlug(): string
    {
        return Slug::create($this->id, $this->name);
    }

    /**
     * @param ?string $playerOnlineId whose trophies the page shows
     */
    #[\NoDiscard]
    public function getPath(?string $playerOnlineId = null): string
    {
        return RouteName::Game->getPath($this->getSlug(), $playerOnlineId);
    }

    #[\NoDiscard]
    public function getIconPath(): string
    {
        return PsnImageType::Title->getPath($this->iconUrl, $this->platform);
    }

    /**
     * The proportions that Sony's pictures have on the platform, as CSS. They keep room for a picture until it's there.
     */
    #[\NoDiscard]
    public function getIconRatio(): string
    {
        return Platform::usesPlayStation5Assets($this->platform) ? '1' : '320 / 176';
    }

    /**
     * What tells it from the other versions of a merged game, such as "PS4 (EU)".
     */
    #[\NoDiscard]
    public function getVersionLabel(): string
    {
        return str_replace(',', '/', $this->platform) . ($this->region === null ? '' : " ({$this->region})");
    }

    /**
     * Whether the trophies count on the leaderboards.
     */
    public function isCounted(): bool
    {
        return $this->status === GameAvailabilityStatus::NORMAL;
    }

    /**
     * The platforms as HTML.
     *
     * @param string $spacing classes for the space around each platform
     */
    #[\NoDiscard]
    public function renderPlatforms(string $spacing = 'me-1'): string
    {
        $html = '';

        foreach (CommaSeparatedValues::parseTrimmed($this->platform) as $platform) {
            $html .= '<span class="badge rounded-pill text-bg-primary p-2 ' . $spacing . '">'
                . Html::escape($platform) . '</span> ';
        }

        return $html;
    }

    /**
     * Why the trophies don't count, such as "Delisted", as HTML. Empty for other games.
     */
    #[\NoDiscard]
    public function renderStatus(): string
    {
        $warning = $this->status->warningMessage();

        return $warning === null ? '' : sprintf(
            '<span class="badge rounded-pill text-bg-warning" title="%s">%s</span>',
            Html::escape($warning),
            Html::escape($this->status->label())
        );
    }
}
