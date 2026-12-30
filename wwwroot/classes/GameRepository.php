<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;

/**
 * Finds the game and the player that the address of a game's page names.
 */
class GameRepository
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * @param string $segment starts with the id of the game, such as 123-game-name
     */
    public function findBySegment(string $segment): ?GameDetails
    {
        $columns = GameDetails::COLUMNS;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                tt.id = :id
            SQL
        );
        $query->bindValue(':id', (int) $segment, PDO::PARAM_INT);
        $query->execute();

        $game = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($game) ? GameDetails::fromRow($game) : null;
    }

    /**
     * @return ?GamePlayer null when there is no such player, or when the profile is private
     */
    public function findPlayer(GameDetails $game, string $onlineId): ?GamePlayer
    {
        $isVisible = PlayerRepository::IS_VISIBLE_SQL;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                p.account_id,
                p.online_id,
                ttp.bronze,
                ttp.silver,
                ttp.gold,
                ttp.platinum,
                ttp.progress
            FROM
                player p
                LEFT JOIN trophy_title_player ttp ON ttp.account_id = p.account_id
                    AND ttp.np_communication_id = :np_communication_id
            WHERE
                p.online_id = :online_id
                AND {$isVisible}
            SQL
        );
        $query->bindValue(':np_communication_id', $game->npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $player = $query->fetch(PDO::FETCH_ASSOC);

        return !is_array($player) ? null : new GamePlayer(
            (string) $player['account_id'],
            (string) $player['online_id'],
            $player['progress'] === null ? null : TrophyProgress::fromRow($player)
        );
    }
}
