<?php

declare(strict_types=1);

namespace PSN100\Game;

use PDO;
use PSN100\GameTrophySort;
use PSN100\PlayerTrophy;
use PSN100\Trophy;
use PSN100\TrophyGroupId;
use PSN100\TrophyProgress;
use PSN100\TrophyTotalsSql;
use PSN100\TrophyType;

/**
 * Reads the trophies of a game.
 *
 * The account id is cast, because MySQL can compare a string and a BIGINT as floating-point numbers.
 */
final readonly class GameTrophyService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * @param ?GamePlayer $player whose trophies to show
     * @param bool $unearnedOnly whether to leave out what the player has earned
     * @return list<PlayerTrophyGroup> the base game first
     */
    public function getTrophyGroups(
        GameDetails $game,
        ?GamePlayer $player,
        GameTrophySort $sort,
        bool $unearnedOnly = false
    ): array {
        $trophiesByGroup = $this->fetchTrophies($game, $player, $sort);
        $progressByGroup = $player?->progress === null ? [] : $this->fetchProgress($game, $player);
        $playerGroups = [];

        foreach ($this->fetchGroups($game) as $group) {
            $progress = $progressByGroup[$group->id] ?? null;
            $trophies = $trophiesByGroup[$group->id] ?? [];

            if ($unearnedOnly) {
                if ($progress !== null && $progress->isCompleted()) {
                    continue;
                }

                $trophies = array_values(
                    array_filter($trophies, static fn (PlayerTrophy $trophy): bool => !$trophy->isEarned)
                );
            }

            $playerGroups[] = new PlayerTrophyGroup($group, $progress, $trophies);
        }

        return $playerGroups;
    }

    /**
     * @return list<GameTrophyGroup>
     */
    private function fetchGroups(GameDetails $game): array
    {
        $columns = GameTrophyGroup::COLUMNS;
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy_group tg
            WHERE
                tg.np_communication_id = :np_communication_id
            ORDER BY
                (tg.group_id != {$defaultGroupId}),
                tg.group_id
            SQL
        );
        $query->bindValue(':np_communication_id', $game->npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return array_map(
            static fn (array $row): GameTrophyGroup => GameTrophyGroup::fromRow($row, $game),
            array_values($query->fetchAll(PDO::FETCH_ASSOC))
        );
    }

    /**
     * What the player has earned of each group, counted from the player's trophies.
     *
     * @return array<string, TrophyProgress> by group id
     */
    private function fetchProgress(GameDetails $game, GamePlayer $player): array
    {
        $countsPerType = TrophyTotalsSql::countsPerType('te.earned = 1');
        $progress = TrophyTotalsSql::PROGRESS;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                tt.group_id,
                ttp.bronze,
                ttp.silver,
                ttp.gold,
                ttp.platinum,
                {$progress} AS progress
            FROM
                trophy_group tt
                LEFT JOIN (
                    SELECT
                        t.group_id,
                        {$countsPerType}
                    FROM
                        trophy t
                        JOIN trophy_meta tm ON tm.trophy_id = t.id
                        LEFT JOIN trophy_earned te ON te.trophy_id = t.id
                            AND te.account_id = CAST(:account_id AS UNSIGNED)
                    WHERE
                        t.np_communication_id = :np_communication_id
                    GROUP BY
                        t.group_id
                ) ttp ON ttp.group_id = tt.group_id
            WHERE
                tt.np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $game->npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_STR);
        $query->execute();

        $progressByGroup = [];

        /** @var array<string, int|string|null> $row */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $progressByGroup[(string) $row['group_id']] = TrophyProgress::fromRow($row);
        }

        return $progressByGroup;
    }

    /**
     * @return array<string, list<PlayerTrophy>> by group id
     */
    private function fetchTrophies(GameDetails $game, ?GamePlayer $player, GameTrophySort $sort): array
    {
        $columns = 't.group_id, ' . Trophy::COLUMNS;
        $earnedJoin = '';

        if ($player !== null) {
            $columns .= ', te.earned, te.earned_date, te.progress';
            $earnedJoin = 'LEFT JOIN trophy_earned te ON te.trophy_id = t.id'
                . ' AND te.account_id = CAST(:account_id AS UNSIGNED)';
        }

        $typeOrder = TrophyType::sqlFieldOrder('t.type');
        $order = match (true) {
            $sort === GameTrophySort::Rarity => "tm.rarity_percent DESC, {$typeOrder}, t.order_id",
            $sort === GameTrophySort::Date && $player !== null
                => "te.trophy_id IS NULL, te.earned_date IS NULL, te.earned_date, {$typeOrder}, t.order_id",
            default => 't.order_id',
        };

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy t
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                {$earnedJoin}
            WHERE
                t.np_communication_id = :np_communication_id
            ORDER BY
                {$order}
            SQL
        );
        $query->bindValue(':np_communication_id', $game->npCommunicationId, PDO::PARAM_STR);

        if ($player !== null) {
            $query->bindValue(':account_id', $player->accountId, PDO::PARAM_STR);
        }

        $query->execute();
        $trophies = [];

        /** @var array<string, mixed> $row */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $trophies[(string) $row['group_id']][] = PlayerTrophy::fromRow($row, Trophy::fromRow($row, $game));
        }

        return $trophies;
    }
}
