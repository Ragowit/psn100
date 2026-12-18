<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;

final readonly class PlayerGamesService
{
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
                %s
            WHERE %s',
            $this->buildBaseGameJoin($filter),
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
    public function getPlayerGames(int $accountId, PlayerGamesFilter $filter): array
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
            'ttp.rarity_points',
            'ttp.in_game_rarity_points',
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
                %s
            WHERE %s
            %s
            LIMIT :offset, :limit',
            implode(', ', $columns),
            $this->buildBaseGameJoin($filter),
            $this->buildWhereClause($filter),
            $this->buildOrderByClause($filter)
        );

        $statement = $this->database->prepare($sql);
        $this->bindCommonParameters($statement, $accountId, $filter, true);
        $statement->bindValue(':offset', $filter->getOffset(), PDO::PARAM_INT);
        $statement->bindValue(':limit', $filter->getLimit(), PDO::PARAM_INT);
        $statement->execute();

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $games = [];
        foreach ($rows as $row) {
            $games[] = PlayerGame::fromArray($row, $this->buildCompletionLabel($row));
        }

        return $games;
    }

    private function buildBaseGameJoin(PlayerGamesFilter $filter): string
    {
        if (!$filter->isBaseSelected()) {
            return '';
        }

        return 'JOIN trophy_group_player tgp ON tgp.account_id = ttp.account_id
                AND tgp.np_communication_id = ttp.np_communication_id
                AND tgp.group_id = ' . TrophyGroupId::Default->toSqlLiteral();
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
            $conditions[] = 'tgp.progress = 100';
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
            PlayerGamesSort::Difficulty => 'ORDER BY in_game_rarity_points DESC, `name`',
            PlayerGamesSort::MaxRarity => 'ORDER BY max_rarity_points DESC, `name`',
            PlayerGamesSort::Name => 'ORDER BY `name`',
            PlayerGamesSort::Rarity => 'ORDER BY rarity_points DESC, `name`',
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
