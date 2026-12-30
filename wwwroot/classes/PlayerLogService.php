<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;

/**
 * Reads the trophies that a player has earned.
 */
final readonly class PlayerLogService
{
    /** How many of the trophies the log shows. */
    public const int LIMIT = 50;

    public function __construct(private PDO $database)
    {
    }

    /**
     * Counts from the stored totals per game instead of joining every earned trophy to its game.
     */
    #[\NoDiscard]
    public function countTrophies(Player $player, PlatformFilter $platforms): int
    {
        if ($player->status->isRestricted()) {
            return 0;
        }

        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $earned = TrophyTotalsSql::EARNED;

        $query = $this->database->prepare(
            <<<SQL
            SELECT SUM({$earned})
            FROM trophy_title_player ttp
            JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
                AND ttm.status != {$mergedStatus}
                AND {$platforms->toSql()}
            SQL
        );
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * The first trophies in the given order. The inner query picks them, and only reads the columns of
     * trophy_earned that idx_te_account_trophy holds, where a player's rows lie next to each other. Any other
     * column, such as progress, costs one random read per earned trophy: many seconds for large accounts.
     *
     * @return list<PlayerTrophy>
     */
    public function getTrophies(Player $player, PlatformFilter $platforms, PlayerLogSort $sort): array
    {
        if ($player->status->isRestricted()) {
            return [];
        }

        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $unobtainableStatus = TrophyMetaStatus::Unobtainable->value;
        $columns = Game::COLUMNS . ', ' . Trophy::COLUMNS;
        $joinOrder = $this->resolveJoinOrder($platforms, $sort);
        $limit = self::LIMIT;
        $orderBy = match ($sort) {
            PlayerLogSort::Date => 'earned_date DESC, trophy_id',
            PlayerLogSort::Rarity => 'tm.rarity_percent, earned_date, trophy_id',
            PlayerLogSort::Difficulty => 'tm.in_game_rarity_percent, earned_date, trophy_id',
        };

        $sql = <<<SQL
            SELECT
                {$columns},
                page.earned,
                page.earned_date
            FROM (
                SELECT /*+ JOIN_ORDER({$joinOrder}) JOIN_INDEX(te idx_te_account_trophy) */
                    te.trophy_id AS trophy_id,
                    te.earned,
                    te.earned_date
                FROM trophy_title_player ttp
                JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
                JOIN trophy t ON t.np_communication_id = ttp.np_communication_id
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                JOIN trophy_earned te ON te.trophy_id = t.id AND te.account_id = ttp.account_id
                WHERE ttp.account_id = :account_id
                    AND ttm.status != {$mergedStatus}
                    AND tm.status != {$unobtainableStatus}
                    AND te.earned = 1
                    AND {$platforms->toSql()}
                ORDER BY {$orderBy}
                LIMIT {$limit}
            ) page
            JOIN trophy t ON t.id = page.trophy_id
            JOIN trophy_meta tm ON tm.trophy_id = page.trophy_id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            ORDER BY {$orderBy}
        SQL;

        $query = $this->database->prepare($sql);
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->execute();

        return array_map(PlayerTrophy::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * The newest trophies are found by reading the player's trophies by date until there are enough of them.
     * Everything else has to look at all trophies that match, so it starts from the player's games and
     * never reads the trophies of merged games: four of five trophies for the largest account. Left to
     * itself, MySQL can start from every game on a platform and read trophy_earned by its primary key,
     * which took that account 13 seconds.
     */
    private function resolveJoinOrder(PlatformFilter $platforms, PlayerLogSort $sort): string
    {
        return $sort === PlayerLogSort::Date && $platforms->isEmpty()
            ? 'te, t, ttm, tm'
            : 'ttp, ttm, tt, t, te, tm';
    }
}
