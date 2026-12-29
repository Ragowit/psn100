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
        ?Randomizer $randomizer = null,
    ) {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    /**
     * @return list<GameListItem>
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

        return array_map(GameListItem::fromRow(...), $rows);
    }

    private function buildSelectableQuery(PlayerRandomGamesFilter $filter): string
    {
        return 'SELECT ' . GameListItem::COLUMNS . self::FROM_TITLES . $this->buildEligibilityConditions($filter);
    }

    /**
     * Games the player has not completed. The player's completed games are read
     * once as an anti-join, so the cost does not grow with one trophy_title_player
     * lookup per game in the catalog.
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
     * @return list<array<string, mixed>>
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
        $statement->bindValue(':completed_account_id', $accountId, PDO::PARAM_INT);

        foreach ($ids as $index => $id) {
            $statement->bindValue(':id_' . $index, $id, PDO::PARAM_INT);
        }

        $statement->execute();

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->randomizer->shuffleArray($statement->fetchAll(PDO::FETCH_ASSOC));

        return $rows;
    }
}
