<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;
use PSN100\Game\GameTrophyGroup;

final readonly class HomepageContentService
{
    private const int DEFAULT_NEW_GAME_LIMIT = 8;
    private const int DEFAULT_NEW_DLCS_LIMIT = 8;
    private const int DEFAULT_POPULAR_GAME_LIMIT = 10;

    public function __construct(private PDO $database)
    {
    }

    /**
     * @return list<GameListItem>
     */
    public function getNewGames(int $limit = self::DEFAULT_NEW_GAME_LIMIT): array
    {
        $columns = GameListItem::COLUMNS;
        $mergedStatus = GameAvailabilityStatus::MERGED->value;

        return array_map(GameListItem::fromRow(...), $this->fetchRows(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                ttm.status <> {$mergedStatus}
            ORDER BY
                tt.id DESC
            LIMIT
                :limit
            SQL,
            $limit
        ));
    }

    /**
     * @return list<GameTrophyGroup>
     */
    public function getNewDlcs(int $limit = self::DEFAULT_NEW_DLCS_LIMIT): array
    {
        $columns = Game::COLUMNS . ', ' . GameTrophyGroup::COLUMNS;
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();

        return array_map(
            static fn (array $row): GameTrophyGroup => GameTrophyGroup::fromRow($row, Game::fromRow($row)),
            $this->fetchRows(
                <<<SQL
                SELECT
                    {$columns}
                FROM
                    trophy_group tg
                    JOIN trophy_title tt USING (np_communication_id)
                    JOIN trophy_title_meta ttm USING (np_communication_id)
                WHERE
                    ttm.status <> {$mergedStatus}
                    AND tg.group_id <> {$defaultGroupId}
                ORDER BY
                    tg.id DESC
                LIMIT
                    :limit
                SQL,
                $limit
            )
        );
    }

    /**
     * @return list<HomepagePopularGame>
     */
    public function getPopularGames(
        HomepagePopularGamesFilter $filter,
        int $limit = self::DEFAULT_POPULAR_GAME_LIMIT
    ): array {
        $columns = Game::COLUMNS;
        $whereClause = implode(' AND ', $this->buildPopularGamesWhereClauses($filter));

        return array_map(
            static fn (array $row): HomepagePopularGame => new HomepagePopularGame(
                Game::fromRow($row),
                (int) $row['recent_players']
            ),
            $this->fetchRows(
                <<<SQL
                SELECT
                    {$columns},
                    ttm.recent_players
                FROM
                    trophy_title tt
                    JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
                WHERE
                    {$whereClause}
                ORDER BY
                    ttm.recent_players DESC
                LIMIT
                    :limit
                SQL,
                $limit
            )
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchRows(string $sql, int $limit): array
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $query->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function buildPopularGamesWhereClauses(HomepagePopularGamesFilter $filter): array
    {
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $conditions = ["ttm.status <> {$mergedStatus}"];

        if ($filter->isExclusiveOnly() && $filter->hasPlatformFilter()) {
            $conditions[] = 'tt.platform = ' . $this->database->quote($filter->getPlatformDatabaseValue());
        } elseif ($filter->isExclusiveOnly()) {
            $conditions[] = "tt.platform NOT LIKE '%,%'";
        } elseif ($filter->hasPlatformFilter()) {
            $platform = Platform::tryFrom($filter->getPlatform());
            if ($platform !== null) {
                $conditions[] = PlatformSql::conditionFor($platform);
            }
        }

        return $conditions;
    }
}
