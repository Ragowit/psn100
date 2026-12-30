<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;

/**
 * Finds the trophy and the player that the address of a trophy's page names.
 */
class TrophyRepository
{
    public function __construct(private readonly PDO $database)
    {
    }

    /**
     * @param string $segment starts with the id of the trophy, such as 123-trophy-name
     */
    public function findBySegment(string $segment): ?Trophy
    {
        $columns = Game::COLUMNS . ', ' . Trophy::COLUMNS;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy t
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            WHERE
                t.id = :id
            SQL
        );
        $query->bindValue(':id', (int) $segment, PDO::PARAM_INT);
        $query->execute();

        $trophy = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($trophy) ? Trophy::fromRow($trophy) : null;
    }

    /**
     * @return ?TrophyPlayer null when there is no such player, or when the profile is private
     */
    public function findPlayer(Trophy $trophy, string $onlineId): ?TrophyPlayer
    {
        $isVisible = PlayerRepository::IS_VISIBLE_SQL;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                p.account_id,
                p.online_id,
                te.earned,
                te.earned_date,
                te.progress
            FROM
                player p
                LEFT JOIN trophy_earned te ON te.account_id = p.account_id
                    AND te.trophy_id = :trophy_id
            WHERE
                p.online_id = :online_id
                AND {$isVisible}
            SQL
        );
        $query->bindValue(':trophy_id', $trophy->id, PDO::PARAM_INT);
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $player = $query->fetch(PDO::FETCH_ASSOC);

        return !is_array($player) ? null : new TrophyPlayer(
            (string) $player['account_id'],
            (string) $player['online_id'],
            PlayerTrophy::fromRow($player, $trophy)
        );
    }
}
