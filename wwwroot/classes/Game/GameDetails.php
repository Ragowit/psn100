<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\CommaSeparatedValues;
use PSN100\GameAvailabilityStatus;
use PSN100\Image\PsnImageType;
use PSN100\TrophyCounts;

/**
 * A game with everything that its own pages show.
 */
final readonly class GameDetails extends Game
{
    /**
     * What fromRow() reads, from trophy_title tt and trophy_title_meta ttm.
     */
    public const string COLUMNS = parent::COLUMNS . ', tt.np_communication_id, tt.set_version, tt.bronze, tt.silver,'
        . ' tt.gold, tt.platinum, ttm.parent_np_communication_id, ttm.psnprofiles_id, ttm.message,'
        . ' ttm.owners_completed, ttm.owners, ttm.difficulty, ttm.rarity_points, ttm.in_game_rarity_points,'
        . ' ttm.obsolete_ids';

    /**
     * @param list<int> $obsoleteGameIds the games to play instead of this one
     */
    public function __construct(
        int $id,
        string $name,
        public string $npCommunicationId,
        string $iconUrl = PsnImageType::NO_FILE,
        string $platform = '',
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
        ?string $region = null,
        public ?string $parentNpCommunicationId = null,
        public ?int $psnprofilesId = null,
        public string $setVersion = '',
        public string $message = '',
        public TrophyCounts $trophies = new TrophyCounts(),
        public int $ownersCompleted = 0,
        public int $owners = 0,
        public string $difficulty = '0',
        public int $rarityPoints = 0,
        public int $inGameRarityPoints = 0,
        public array $obsoleteGameIds = [],
    ) {
        parent::__construct($id, $name, $iconUrl, $platform, $status, $region);
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    #[\Override]
    public static function fromRow(array $row): self
    {
        $game = parent::fromRow($row);

        return new self(
            $game->id,
            $game->name,
            (string) $row['np_communication_id'],
            $game->iconUrl,
            $game->platform,
            $game->status,
            $game->region,
            (string) $row['parent_np_communication_id'] ?: null,
            $row['psnprofiles_id'] === null ? null : (int) $row['psnprofiles_id'],
            (string) $row['set_version'],
            (string) $row['message'],
            TrophyCounts::fromRow($row),
            (int) $row['owners_completed'],
            (int) $row['owners'],
            (string) $row['difficulty'],
            (int) $row['rarity_points'],
            (int) $row['in_game_rarity_points'],
            array_map(intval(...), CommaSeparatedValues::parseTrimmed((string) $row['obsolete_ids'])),
        );
    }
}
