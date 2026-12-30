<?php

declare(strict_types=1);

namespace PSN100;

use DateTimeImmutable;
use PDO;

final readonly class PlayerTimelineService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Null without anything to show, which is also the case for the players whose trophies the pages don't show.
     */
    public function getTimelineData(Player $player, PlayerTimelineView $view): ?PlayerTimelineData
    {
        if ($player->status->isRestricted()) {
            return null;
        }

        $timeline = match ($view) {
            PlayerTimelineView::Games => $this->gamesSql(),
            PlayerTimelineView::Groups => $this->groupsSql(),
        };

        // A base game has no group id, so it comes before its add-ons from the same day.
        $statement = $this->database->prepare(
            <<<SQL
            WITH timeline AS (
                {$timeline}
            )
            SELECT
                game_id,
                name,
                group_id,
                group_name,
                progress,
                first_trophy,
                last_trophy,
                MIN(first_trophy) OVER () AS timeline_start,
                MAX(last_trophy) OVER () AS timeline_end
            FROM timeline
            ORDER BY first_trophy, game_id, group_id
            SQL
        );
        $statement->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        if ($rows === []) {
            return null;
        }

        $bounds = array_first($rows);
        $timelineStart = new DateTimeImmutable((string) $bounds['timeline_start']);
        $timelineEnd = new DateTimeImmutable((string) $bounds['timeline_end']);
        $startDate = $timelineStart->modify('first day of this month');
        $endDate = $timelineEnd->modify('first day of next month');

        $entries = array_map(
            PlayerTimelineEntry::fromRow(...),
            $rows
        );

        return new PlayerTimelineData($startDate, $endDate, $entries);
    }

    private function gamesSql(): string
    {
        return <<<SQL
            SELECT
                tt.id AS game_id,
                tt.name,
                NULL AS group_id,
                NULL AS group_name,
                ttp.progress,
                DATE(COALESCE(ttp.first_trophy_date, ttp.last_updated_date)) AS first_trophy,
                DATE(COALESCE(ttp.last_trophy_date, ttp.last_updated_date)) AS last_trophy
            {$this->fromPlayedGames()}
            SQL;
    }

    /**
     * A game without add-ons is the same bar as in the other view. Nothing stores what a player has
     * earned per trophy group, so only the trophies of the games with add-ons are counted.
     */
    private function groupsSql(): string
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $countsPerType = TrophyTotalsSql::countsPerType();
        $progress = TrophyTotalsSql::PROGRESS;

        return <<<SQL
            WITH game AS (
                SELECT
                    tt.id,
                    tt.name,
                    ttp.np_communication_id,
                    ttp.account_id,
                    ttp.progress,
                    ttp.first_trophy_date,
                    ttp.last_trophy_date,
                    ttp.last_updated_date,
                    EXISTS (
                        SELECT 1
                        FROM trophy_group tg
                        WHERE tg.np_communication_id = ttp.np_communication_id
                            AND tg.group_id <> {$defaultGroupId}
                    ) AS has_add_ons
                {$this->fromPlayedGames()}
            )
            SELECT
                id AS game_id,
                name,
                NULL AS group_id,
                NULL AS group_name,
                progress,
                DATE(COALESCE(first_trophy_date, last_updated_date)) AS first_trophy,
                DATE(COALESCE(last_trophy_date, last_updated_date)) AS last_trophy
            FROM game
            WHERE has_add_ons = 0
            UNION ALL
            SELECT
                game.id,
                game.name,
                NULLIF(tt.group_id, {$defaultGroupId}),
                tt.name,
                {$progress},
                DATE(COALESCE(ttp.first_trophy_date, game.last_updated_date)),
                DATE(COALESCE(ttp.last_trophy_date, game.last_updated_date))
            FROM (
                SELECT /*+ JOIN_ORDER(game, t, te, tm) JOIN_INDEX(te idx_te_account_trophy) */
                    t.np_communication_id,
                    t.group_id,
                    {$countsPerType},
                    MIN(te.earned_date) AS first_trophy_date,
                    MAX(te.earned_date) AS last_trophy_date
                FROM game
                JOIN trophy t ON t.np_communication_id = game.np_communication_id
                JOIN trophy_earned te ON te.trophy_id = t.id
                    AND te.account_id = game.account_id
                    AND te.earned = 1
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                WHERE game.has_add_ons = 1
                GROUP BY t.np_communication_id, t.group_id
            ) ttp
            JOIN trophy_group tt ON tt.np_communication_id = ttp.np_communication_id AND tt.group_id = ttp.group_id
            JOIN game ON game.np_communication_id = ttp.np_communication_id
            SQL;
    }

    /**
     * The player's games with at least one earned trophy; first_trophy_date is NULL when none has a date.
     */
    private function fromPlayedGames(): string
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $earned = TrophyTotalsSql::EARNED;

        return <<<SQL
            FROM trophy_title_player ttp
            JOIN trophy_title tt ON tt.np_communication_id = ttp.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
                AND ttm.status = {$normalGameStatus}
                AND (ttp.first_trophy_date IS NOT NULL OR {$earned} > 0)
            SQL;
    }
}
