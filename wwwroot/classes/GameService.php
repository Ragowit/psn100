<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayerProgress;
use PSN100\Game\GameTrophyGroupPlayer;

readonly class GameService
{
    public function __construct(private PDO $database)
    {
    }

    public function getGame(int $gameId): ?GameDetails
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                tt.id,
                tt.np_communication_id,
                tt.name,
                tt.detail,
                tt.icon_url,
                tt.platform,
                tt.bronze,
                tt.silver,
                tt.gold,
                tt.platinum,
                tt.set_version,
                ttm.message,
                ttm.status,
                ttm.recent_players,
                ttm.owners_completed,
                ttm.owners,
                ttm.difficulty,
                ttm.psnprofiles_id,
                ttm.parent_np_communication_id,
                ttm.region,
                ttm.rarity_points,
                ttm.in_game_rarity_points,
                ttm.obsolete_ids
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                tt.id = :id
            SQL
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $game = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($game)) {
            return null;
        }

        return GameDetails::fromArray($game);
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function resolveSort(array $queryParameters): GameTrophySort
    {
        return GameTrophySort::fromMixed($queryParameters['sort'] ?? null);
    }

    public function getPlayerAccountId(string $onlineId): ?string
    {
        return (new GamePlayerProgressService($this->database))->getPlayerAccountId($onlineId);
    }

    public function getGamePlayer(string $npCommunicationId, int|string $accountId): ?GamePlayerProgress
    {
        return (new GamePlayerProgressService($this->database))->getGamePlayer($npCommunicationId, (string) $accountId);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTrophyGroups(string $npCommunicationId): array
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                *
            FROM
                trophy_group
            WHERE
                np_communication_id = :np_communication_id
            ORDER BY
                (group_id != {$defaultGroupId}),
                group_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $groups = $query->fetchAll(PDO::FETCH_ASSOC);

        return $groups;
    }

    /**
     * What a player has earned of each trophy group in a game, counted from the player's trophies.
     *
     * @return array<string, GameTrophyGroupPlayer> by group id
     */
    public function getTrophyGroupPlayers(string $npCommunicationId, int|string $accountId): array
    {
        $accountIdParameter = $this->getAccountIdParameter();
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
                            AND te.account_id = {$accountIdParameter}
                    WHERE
                        t.np_communication_id = :np_communication_id
                    GROUP BY
                        t.group_id
                ) ttp ON ttp.group_id = tt.group_id
            WHERE
                tt.np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':account_id', (string) $accountId, PDO::PARAM_STR);
        $query->execute();

        $groupPlayers = [];

        /** @var array<string, int|string|null> $row */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $groupPlayers[(string) $row['group_id']] = GameTrophyGroupPlayer::fromArray($row);
        }

        return $groupPlayers;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getTrophies(
        string $npCommunicationId,
        string $groupId,
        int|string|null $accountId,
        GameTrophySort $sort
    ): array {
        if ($accountId !== null) {
            $accountIdParameter = $this->getAccountIdParameter();
            $sql = <<<SQL
                SELECT
                    t.id,
                    t.order_id,
                    t.type,
                    t.name,
                    t.detail,
                    t.icon_url,
                    tm.rarity_percent,
                    tm.in_game_rarity_percent,
                    tm.status,
                    t.progress_target_value,
                    t.reward_name,
                    t.reward_image_url,
                    CASE
                        WHEN te.trophy_id IS NULL THEN NULL
                        ELSE IFNULL(te.earned_date, 'No Timestamp')
                    END AS earned_date,
                    te.progress,
                    te.earned
                FROM
                    trophy t
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                LEFT JOIN trophy_earned te ON te.trophy_id = t.id AND te.account_id = {$accountIdParameter}
                WHERE
                    t.np_communication_id = :np_communication_id
                    AND t.group_id = :group_id
            SQL;

            $sql .= $this->buildAccountSortSql($sort);

            $query = $this->database->prepare($sql);
            $query->bindValue(':account_id', (string) $accountId, PDO::PARAM_STR);
        } else {
            $sql = <<<'SQL'
                SELECT
                    t.id,
                    t.order_id,
                    t.type,
                    t.name,
                    t.detail,
                    t.icon_url,
                    tm.rarity_percent,
                    tm.in_game_rarity_percent,
                    tm.status,
                    t.progress_target_value,
                    t.reward_name,
                    t.reward_image_url
                FROM
                    trophy t
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                WHERE
                    t.np_communication_id = :np_communication_id
                    AND t.group_id = :group_id
            SQL;

            $sql .= $this->buildPublicSortSql($sort);

            $query = $this->database->prepare($sql);
        }

        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->execute();

        $trophies = $query->fetchAll(PDO::FETCH_ASSOC);

        return $trophies;
    }

    private function getAccountIdParameter(): string
    {
        // MySQL can compare a string and a BIGINT as floating-point numbers.
        return $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'CAST(:account_id AS UNSIGNED)'
            : ':account_id';
    }

    private function buildAccountSortSql(GameTrophySort $sort): string
    {
        $trophyTypeSort = TrophyType::sqlFieldOrder('t.type');

        return match ($sort) {
            GameTrophySort::Date => " ORDER BY te.trophy_id IS NULL, te.earned_date IS NULL, te.earned_date, "
                . "{$trophyTypeSort}, t.order_id",
            GameTrophySort::Rarity => " ORDER BY tm.rarity_percent DESC, {$trophyTypeSort}, t.order_id",
            GameTrophySort::Default => ' ORDER BY t.order_id',
        };
    }

    private function buildPublicSortSql(GameTrophySort $sort): string
    {
        if ($sort !== GameTrophySort::Rarity) {
            return ' ORDER BY t.order_id';
        }

        $trophyTypeSort = TrophyType::sqlFieldOrder('t.type');

        return " ORDER BY tm.rarity_percent DESC, {$trophyTypeSort}, t.order_id";
    }
}
