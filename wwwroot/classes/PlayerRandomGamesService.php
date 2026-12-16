<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use Random\Randomizer;

readonly class PlayerRandomGamesService
{
    private const string FROM_TITLES = <<<'SQL'

         FROM trophy_title tt
        JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id

        SQL;

    private Randomizer $randomizer;

    public function __construct(
        private PDO $database,
        private Utility $utility,
        ?Randomizer $randomizer = null,
    ) {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    /**
     * @return PlayerRandomGame[]
     */
    public function getRandomGames(int $accountId, PlayerRandomGamesFilter $filter, int $limit = 8): array
    {
        $limit = max(1, $limit);

        $eligibleIds = $this->fetchEligibleIds($accountId, $filter);
        if ($eligibleIds === []) {
            return [];
        }

        $sampledIds = $this->sampleEligibleIds($eligibleIds, $limit);
        if ($sampledIds === []) {
            return [];
        }

        $rows = $this->fetchSampledGames($accountId, $filter, $sampledIds);

        return array_map(
            fn(array $gameData): PlayerRandomGame => PlayerRandomGame::fromArray($gameData, $this->utility),
            $rows
        );
    }

    private function buildSelectableQuery(PlayerRandomGamesFilter $filter): string
    {
        return <<<'SQL'
            SELECT
                tt.id,
                tt.np_communication_id,
                tt.name,
                tt.icon_url,
                tt.platform,
                ttm.owners,
                ttm.difficulty,
                tt.platinum,
                tt.gold,
                tt.silver,
                tt.bronze,
                ttm.rarity_points,
                ttm.in_game_rarity_points,
                ttp.progress
            SQL
            . self::FROM_TITLES
            . <<<'SQL'
            LEFT JOIN trophy_title_player ttp ON
                ttp.np_communication_id = tt.np_communication_id
                AND ttp.account_id = :account_id
            SQL
            . $this->buildEligibilityConditions($filter);
    }

    /**
     * Games the player has not completed. The player's completed games are read
     * through idx_ttp_account_id_progress_updated as an anti-join, so the cost
     * no longer grows with one trophy_title_player lookup per game in the catalog.
     */
    private function buildEligibilityConditions(PlayerRandomGamesFilter $filter): string
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;

        $sql = <<<SQL
            WHERE
                ttm.status = {$normalGameStatus}
                AND NOT EXISTS (
                    SELECT 1
                    FROM trophy_title_player completed
                    WHERE completed.account_id = :completed_account_id
                        AND completed.progress = 100
                        AND completed.np_communication_id = tt.np_communication_id
                )
        SQL;

        $sql .= $this->buildPlatformFilter($filter);

        return $sql;
    }

    private function buildPlatformFilter(PlayerRandomGamesFilter $filter): string
    {
        $selected = [];
        foreach (array_keys(PlatformSql::CONDITIONS) as $filterKey) {
            if ($filter->isPlatformSelected($filterKey)) {
                $selected[] = $filterKey;
            }
        }

        return PlatformSql::buildOrClause($selected);
    }

    /**
     * @return list<int>
     */
    private function fetchEligibleIds(int $accountId, PlayerRandomGamesFilter $filter): array
    {
        $sql = 'SELECT tt.id' . self::FROM_TITLES . $this->buildEligibilityConditions($filter);

        $statement = $this->database->prepare($sql);
        $statement->bindValue(':completed_account_id', $accountId, PDO::PARAM_INT);
        $statement->execute();

        $results = $statement->fetchAll(PDO::FETCH_COLUMN);
        if ($results === []) {
            return [];
        }

        return $results
            |> (fn(array $ids): array => array_map(intval(...), $ids))
            |> array_values(...);
    }

    /**
     * @param list<int> $eligibleIds
     * @return list<int>
     */
    private function sampleEligibleIds(array $eligibleIds, int $limit): array
    {
        if ($eligibleIds === []) {
            return [];
        }

        if (count($eligibleIds) <= $limit) {
            return $this->randomizer->shuffleArray($eligibleIds);
        }

        return $eligibleIds
            |> $this->randomizer->shuffleArray(...)
            |> (fn(array $ids): array => array_slice($ids, 0, $limit));
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>>
     */
    private function fetchSampledGames(
        int $accountId,
        PlayerRandomGamesFilter $filter,
        array $ids,
    ): array {
        if ($ids === []) {
            return [];
        }

        $placeholders = [];
        foreach ($ids as $index => $_) {
            $placeholders[] = ':id_' . $index;
        }

        $sql = $this->buildSelectableQuery($filter)
            . sprintf(' AND tt.id IN (%s)', implode(', ', $placeholders));

        $statement = $this->database->prepare($sql);
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->bindValue(':completed_account_id', $accountId, PDO::PARAM_INT);

        foreach ($ids as $index => $id) {
            $statement->bindValue(':id_' . $index, $id, PDO::PARAM_INT);
        }

        $statement->execute();

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        if ($rows === []) {
            return [];
        }

        $rows = $rows
            |> (fn(array $rows): array => array_filter($rows, is_array(...)))
            |> array_values(...);

        $rows = $this->randomizer->shuffleArray($rows);

        return $rows;
    }
}
