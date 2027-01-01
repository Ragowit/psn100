<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;

final readonly class PlayerGamesService
{
    private const int PAGE_SIZE = 50;

    public function __construct(
        private PDO $database,
        private SearchQueryHelper $searchQueryHelper
    ) {
    }

    /**
     * The list is empty for the players whose trophies the pages don't show.
     */
    #[\NoDiscard]
    public function createPaginator(Player $player, PlayerGamesFilter $filter, int $requestedPage): Paginator
    {
        $count = $player->status->isRestricted() ? 0 : $this->countGames($player, $filter);

        return new Paginator($requestedPage, $count, self::PAGE_SIZE);
    }

    /**
     * @return list<PlayerGame>
     */
    public function getGames(Player $player, PlayerGamesFilter $filter, Paginator $paginator): array
    {
        if ($paginator->getTotalCount() === 0) {
            return [];
        }

        $columns = [
            PlayerGame::COLUMNS,
            'ttp.np_communication_id',
            'ttp.first_trophy_date',
            'ttp.last_trophy_date',
        ];

        $columns = $this->searchQueryHelper->addFulltextSelectColumns(
            $columns,
            'tt.name',
            $filter->search !== '',
            $filter->search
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
        $this->bindCommonParameters($statement, $player, $filter, true);
        $statement->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $statement->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $rarityPoints = $this->fetchRarityPoints($player, array_column($rows, 'np_communication_id'));

        $games = [];
        foreach ($rows as $row) {
            $row += $rarityPoints[$row['np_communication_id']] ?? [];
            $games[] = PlayerGame::fromRow($row, $this->buildCompletionLabel($row));
        }

        return $games;
    }

    private function countGames(Player $player, PlayerGamesFilter $filter): int
    {
        $statement = $this->database->prepare(
            'SELECT COUNT(*)
            FROM trophy_title_player ttp
                JOIN trophy_title tt USING (np_communication_id)
                JOIN trophy_title_meta ttm USING (np_communication_id)
            WHERE ' . $this->buildWhereClause($filter)
        );
        $this->bindCommonParameters($statement, $player, $filter, false);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * What the player's trophies in the given games are worth with today's rarity. The fixed order
     * keeps MySQL from starting with everything the player has ever earned.
     *
     * @param list<string> $npCommunicationIds
     * @return array<string, array<string, int|string>> rarity_points and in_game_rarity_points by game
     */
    private function fetchRarityPoints(Player $player, array $npCommunicationIds): array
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
        $query->bindValue(1, $player->accountId, PDO::PARAM_INT);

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
            $filter->search !== '',
            'tt.name',
            $filter->search
        );

        if ($filter->completed) {
            $conditions[] = 'ttp.progress = 100';
        }

        if ($filter->uncompleted) {
            $conditions[] = 'ttp.progress < 100';
        }

        if ($filter->baseCompleted) {
            $conditions[] = $this->buildBaseCompletedCondition();
        }

        $conditions[] = $filter->platforms->toSql();

        return implode(' AND ', $conditions);
    }

    /**
     * Games that are otherwise the same are ordered by their ids, so that each of them is on one page only.
     */
    private function buildOrderByClause(PlayerGamesFilter $filter): string
    {
        return match ($filter->sort) {
            PlayerGamesSort::MaxDifficulty => 'ORDER BY max_in_game_rarity_points DESC, tt.name, tt.id',
            PlayerGamesSort::Difficulty =>
                "ORDER BY {$this->buildPointsExpression('in_game_rarity_point')} DESC, tt.name, tt.id",
            PlayerGamesSort::MaxRarity => 'ORDER BY max_rarity_points DESC, tt.name, tt.id',
            PlayerGamesSort::Name => 'ORDER BY tt.name, tt.id',
            PlayerGamesSort::Rarity =>
                "ORDER BY {$this->buildPointsExpression('rarity_point')} DESC, tt.name, tt.id",
            PlayerGamesSort::Search => 'ORDER BY exact_match DESC, prefix_match DESC, score DESC, tt.name, tt.id',
            PlayerGamesSort::Date => 'ORDER BY ttp.last_updated_date DESC, tt.id',
        };
    }

    private function bindCommonParameters(
        PDOStatement $statement,
        Player $player,
        PlayerGamesFilter $filter,
        bool $bindPrefix
    ): void {
        $statement->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);

        if ($filter->search !== '') {
            $this->searchQueryHelper->bindSearchParameters($statement, $filter->search, $bindPrefix);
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
