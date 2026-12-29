<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;

final readonly class PlayerGamesService
{
    public const int PAGE_SIZE = 50;

    public function __construct(
        private PDO $database,
        private SearchQueryHelper $searchQueryHelper
    ) {
    }

    public function countPlayerGames(int $accountId, PlayerGamesFilter $filter): int
    {
        $sql = sprintf(
            'SELECT COUNT(*)
            FROM trophy_title_player ttp
                JOIN trophy_title tt USING (np_communication_id)
                JOIN trophy_title_meta ttm USING (np_communication_id)
            WHERE %s',
            $this->buildWhereClause($filter)
        );

        $statement = $this->database->prepare($sql);
        $this->bindCommonParameters($statement, $accountId, $filter, false);
        $statement->execute();

        $count = $statement->fetchColumn();

        return $count === false ? 0 : (int) $count;
    }

    /**
     * @return PlayerGame[]
     */
    public function getPlayerGames(int $accountId, PlayerGamesFilter $filter, Paginator $paginator): array
    {
        $columns = [
            'tt.id',
            'tt.np_communication_id',
            'tt.name',
            'tt.icon_url',
            'tt.platform',
            'tt.bronze AS max_bronze',
            'tt.silver AS max_silver',
            'tt.gold AS max_gold',
            'tt.platinum AS max_platinum',
            'ttm.status AS status',
            'ttm.rarity_points AS max_rarity_points',
            'ttm.in_game_rarity_points AS max_in_game_rarity_points',
            'ttp.bronze',
            'ttp.silver',
            'ttp.gold',
            'ttp.platinum',
            'ttp.progress',
            'ttp.last_updated_date',
            'ttp.first_trophy_date',
            'ttp.last_trophy_date',
        ];

        $columns = $this->searchQueryHelper->addFulltextSelectColumns(
            $columns,
            'tt.name',
            $filter->shouldIncludeScoreColumn(),
            $filter->getSearch()
        );

        $sql = sprintf(
            'SELECT %s
            FROM trophy_title_player ttp
                JOIN trophy_title tt USING (np_communication_id)
                JOIN trophy_title_meta ttm USING (np_communication_id)
            WHERE %s
            %s
            LIMIT :offset, :limit',
            implode(', ', $columns),
            $this->buildWhereClause($filter),
            $this->buildOrderByClause($filter)
        );

        $statement = $this->database->prepare($sql);
        $this->bindCommonParameters($statement, $accountId, $filter, true);
        $statement->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $statement->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $rarityPoints = $this->fetchRarityPoints($accountId, array_column($rows, 'np_communication_id'));

        $games = [];
        foreach ($rows as $row) {
            $row += $rarityPoints[$row['np_communication_id']] ?? [];
            $games[] = PlayerGame::fromArray($row, $this->buildCompletionLabel($row));
        }

        return $games;
    }

    /**
     * What the player's trophies in the given games are worth with today's rarity. The fixed order
     * keeps MySQL from starting with everything the player has ever earned.
     *
     * @param list<string> $npCommunicationIds
     * @return array<string, array<string, int|string>> rarity_points and in_game_rarity_points by game
     */
    private function fetchRarityPoints(int $accountId, array $npCommunicationIds): array
    {
        if ($npCommunicationIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($npCommunicationIds), '?'));
        $query = $this->database->prepare(
            <<<SQL
            SELECT /*+ JOIN_ORDER(t, te, tm) JOIN_INDEX(te idx_te_account_trophy) */
                t.np_communication_id,
                SUM(tm.rarity_point) AS rarity_points,
                SUM(tm.in_game_rarity_point) AS in_game_rarity_points
            FROM trophy t
                JOIN trophy_earned te ON te.trophy_id = t.id AND te.account_id = ? AND te.earned = 1
                JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE t.np_communication_id IN ({$placeholders})
            GROUP BY t.np_communication_id
            SQL
        );
        $query->bindValue(1, $accountId, PDO::PARAM_INT);

        foreach ($npCommunicationIds as $index => $npCommunicationId) {
            $query->bindValue($index + 2, $npCommunicationId, PDO::PARAM_STR);
        }

        $query->execute();

        /** @var array<string, array<string, int|string>> $rarityPoints */
        $rarityPoints = $query->fetchAll(PDO::FETCH_ASSOC | PDO::FETCH_UNIQUE);

        return $rarityPoints;
    }

    /**
     * The same points, to sort all the player's games by. A completed game is worth all its points, so
     * only the trophies of the other games are read. The largest players have completed thousands.
     *
     * @param 'rarity_point'|'in_game_rarity_point' $point column of trophy_meta
     */
    private function buildPointsExpression(string $point): string
    {
        return "CASE
                WHEN ttp.progress = 100 THEN ttm.{$point}s
                ELSE COALESCE((
                    SELECT /*+ JOIN_ORDER(t, te, tm) JOIN_INDEX(te idx_te_account_trophy) */
                        SUM(tm.{$point})
                    FROM trophy t
                        JOIN trophy_earned te ON te.trophy_id = t.id
                            AND te.account_id = ttp.account_id
                            AND te.earned = 1
                        JOIN trophy_meta tm ON tm.trophy_id = t.id
                    WHERE t.np_communication_id = ttp.np_communication_id
                ), 0)
            END";
    }

    /**
     * Whether the player has earned every obtainable trophy of the base game. The trophies only have
     * to be read for games that are not completed, but where the player has earned at least as many
     * trophies of each type as the base game has. They are looked up by tg.group_id because MySQL
     * would otherwise read them before it compares the numbers.
     */
    private function buildBaseCompletedCondition(): string
    {
        $defaultGroupId = TrophyGroupId::Default->toSqlLiteral();
        $obtainable = TrophyMetaStatus::Obtainable->value;

        return "(
                ttp.progress = 100
                OR EXISTS (
                    SELECT 1
                    FROM trophy_group tg
                    WHERE tg.np_communication_id = ttp.np_communication_id
                        AND tg.group_id = {$defaultGroupId}
                        AND ttp.platinum >= tg.platinum
                        AND ttp.gold >= tg.gold
                        AND ttp.silver >= tg.silver
                        AND ttp.bronze >= tg.bronze
                        AND NOT EXISTS (
                            SELECT /*+ JOIN_INDEX(te idx_te_account_trophy) */ 1
                            FROM trophy t
                                JOIN trophy_meta tm ON tm.trophy_id = t.id
                                LEFT JOIN trophy_earned te ON te.trophy_id = t.id
                                    AND te.account_id = ttp.account_id
                                    AND te.earned = 1
                            WHERE t.np_communication_id = tg.np_communication_id
                                AND t.group_id = tg.group_id
                                AND tm.status = {$obtainable}
                                AND te.trophy_id IS NULL
                        )
                )
            )";
    }

    private function buildWhereClause(PlayerGamesFilter $filter): string
    {
        $mergedStatus = GameAvailabilityStatus::MERGED->value;
        $conditions = [
            "ttm.status != {$mergedStatus}",
            'ttp.account_id = :account_id',
        ];

        $conditions = $this->searchQueryHelper->appendFulltextCondition(
            $conditions,
            $filter->shouldApplyFulltextCondition(),
            'tt.name',
            $filter->getSearch()
        );

        if ($filter->isCompletedSelected()) {
            $conditions[] = 'ttp.progress = 100';
        }

        if ($filter->isUncompletedSelected()) {
            $conditions[] = 'ttp.progress < 100';
        }

        if ($filter->isBaseSelected()) {
            $conditions[] = $this->buildBaseCompletedCondition();
        }

        if ($filter->hasPlatformFilters()) {
            $platformExpression = PlatformSql::buildOrExpression($filter->getPlatforms());
            if ($platformExpression !== null) {
                $conditions[] = $platformExpression;
            }
        }

        return implode(' AND ', $conditions);
    }

    private function buildOrderByClause(PlayerGamesFilter $filter): string
    {
        return match ($filter->getSort()) {
            PlayerGamesSort::MaxDifficulty => 'ORDER BY max_in_game_rarity_points DESC, `name`',
            PlayerGamesSort::Difficulty =>
                "ORDER BY {$this->buildPointsExpression('in_game_rarity_point')} DESC, `name`",
            PlayerGamesSort::MaxRarity => 'ORDER BY max_rarity_points DESC, `name`',
            PlayerGamesSort::Name => 'ORDER BY `name`',
            PlayerGamesSort::Rarity => "ORDER BY {$this->buildPointsExpression('rarity_point')} DESC, `name`",
            PlayerGamesSort::Search => 'ORDER BY exact_match DESC, prefix_match DESC, score DESC, `name`, tt.id',
            default => 'ORDER BY last_updated_date DESC',
        };
    }

    private function bindCommonParameters(
        PDOStatement $statement,
        int $accountId,
        PlayerGamesFilter $filter,
        bool $bindPrefix
    ): void {
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);

        if ($filter->shouldApplyFulltextCondition()) {
            $this->searchQueryHelper->bindSearchParameters(
                $statement,
                $filter->getSearch(),
                $bindPrefix
            );
        }
    }

    /**
     * Completed games show how long the player took, from the stored first to last trophy date.
     *
     * @param array<string, mixed> $row
     */
    private function buildCompletionLabel(array $row): ?string
    {
        $firstTrophy = $row['first_trophy_date'] ?? null;
        $lastTrophy = $row['last_trophy_date'] ?? null;

        if ((int) ($row['progress'] ?? 0) !== 100 || $firstTrophy === $lastTrophy) {
            return null;
        }

        return $this->formatCompletionLabel($firstTrophy, $lastTrophy);
    }

    private function formatCompletionLabel(mixed $firstTrophy, mixed $lastTrophy): ?string
    {
        if (!is_string($firstTrophy) || $firstTrophy === '' || !is_string($lastTrophy) || $lastTrophy === '') {
            return null;
        }

        try {
            $start = new \DateTimeImmutable($firstTrophy);
            $end = new \DateTimeImmutable($lastTrophy);
        } catch (\DateMalformedStringException) {
            return null;
        }

        $summary = DateDurationSummary::format($start, $end);
        if ($summary === null) {
            return null;
        }

        return 'Completed in ' . $summary;
    }
}
