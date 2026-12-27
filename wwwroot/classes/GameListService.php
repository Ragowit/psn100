<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOStatement;
use PSN100\Igdb\IgdbGameListCondition;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\Igdb\IgdbMergedReleaseDate;
use PSN100\Igdb\IgdbRelation;

final readonly class GameListService
{
    private const int PAGE_LIMIT = 40;

    public function __construct(
        private PDO $database,
        private SearchQueryHelper $searchQueryHelper
    ) {
    }

    public function resolvePlayer(?string $onlineId): ?string
    {
        if ($onlineId === null) {
            return null;
        }

        $onlineId = trim($onlineId);
        if ($onlineId === '' || !PsnOnlineIdValidator::isValidOnlineId($onlineId)) {
            return null;
        }

        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                `status`
            FROM
                player
            WHERE
                online_id = :online_id
            SQL
        );
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $status = $query->fetchColumn();
        if ($status === false) {
            return $onlineId;
        }

        if (PlayerStatus::fromValue((int) $status)->isRestricted()) {
            return null;
        }

        return $onlineId;
    }

    public function getLimit(): int
    {
        return self::PAGE_LIMIT;
    }

    public function getOffset(GameListFilter $filter): int
    {
        return $filter->getOffset(self::PAGE_LIMIT);
    }

    public function countGames(GameListFilter $filter): int
    {
        return $this->fetchCount($filter);
    }

    /**
     * @return GameListItem[]
     */
    public function getGames(GameListFilter $filter): array
    {
        return $this->getGamesPage($filter)->games;
    }

    public function getGamesPage(GameListFilter $filter): GameListPageResult
    {
        $totalGames = $this->fetchCount($filter);
        if ($totalGames <= $this->getOffset($filter)) {
            return new GameListPageResult([], $totalGames);
        }

        // Counting separately lets MySQL stop reading as soon as the page is full.
        $statement = $this->database->prepare($this->buildListQuery($filter));
        $this->bindPlayer($statement, $filter);
        $this->bindCommonParameters($statement, $filter, true);
        $statement->bindValue(':offset', $this->getOffset($filter), PDO::PARAM_INT);
        $statement->bindValue(':limit', self::PAGE_LIMIT, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $games */
        $games = $statement->fetchAll(PDO::FETCH_ASSOC);

        $items = array_map(GameListItem::fromArray(...), $games);

        return new GameListPageResult($items, $totalGames);
    }

    private function bindPlayer(PDOStatement $statement, GameListFilter $filter): void
    {
        $statement->bindValue(':online_id', $filter->getPlayer() ?? '', PDO::PARAM_STR);
    }

    private function bindCommonParameters(PDOStatement $statement, GameListFilter $filter, bool $bindPrefix): void
    {
        if ($filter->shouldApplySearch()) {
            $this->searchQueryHelper->bindSearchParameters(
                $statement,
                $filter->getSearch(),
                $bindPrefix
            );
        }

        $this->buildIgdbCondition($filter)->bind($statement);
    }

    private function buildIgdbCondition(GameListFilter $filter): IgdbGameListCondition
    {
        return IgdbGameListCondition::build($filter->getIgdbFilter(), 'tt.np_communication_id');
    }

    /**
     * Names of the IGDB values the list is filtered on, for the heading above it.
     *
     * @return list<array{label: string, names: list<string>, exact: bool}>
     */
    public function describeIgdbFilter(IgdbGameListFilter $filter): array
    {
        $descriptions = [];
        foreach ($filter->getIdsByRelation() as $relationValue => $ids) {
            $relation = IgdbRelation::from($relationValue);
            $placeholders = implode(', ', array_fill(0, count($ids), '?'));
            $query = $this->database->prepare(
                "SELECT id, `name` FROM igdb_entity WHERE type = ? AND id IN ({$placeholders})"
            );
            $query->bindValue(1, $relation->entityType()->value, PDO::PARAM_INT);
            foreach ($ids as $index => $id) {
                $query->bindValue($index + 2, $id, PDO::PARAM_INT);
            }
            $query->execute();

            $namesById = [];
            foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $namesById[(int) $row['id']] = (string) $row['name'];
            }

            $descriptions[] = [
                'label' => $relation->displayLabel(),
                'names' => array_map(static fn(int $id): string => $namesById[$id] ?? ('#' . $id), $ids),
                'exact' => $filter->isExact($relation),
            ];
        }

        return $descriptions;
    }

    /**
     * Only joins the tables the conditions use. The unfiltered list then counts straight from
     * an index on trophy_title_meta, whose foreign key guarantees the title exists.
     */
    private function buildCountQuery(GameListFilter $filter): string
    {
        $conditions = $this->buildConditions($filter);
        $joins = '';

        if (preg_match('/\btt\./', $conditions) === 1) {
            $joins .= ' JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id';
        }

        if ($filter->shouldFilterUncompleted()) {
            $joins .= ' LEFT JOIN player p ON p.online_id = :online_id'
                . ' LEFT JOIN trophy_title_player ttp ON ttp.np_communication_id = ttm.np_communication_id'
                . ' AND ttp.progress = 100 AND ttp.account_id = p.account_id';
        }

        return "SELECT COUNT(*) FROM trophy_title_meta ttm{$joins} WHERE {$conditions}";
    }

    private function buildListQuery(GameListFilter $filter): string
    {
        $columns = [
            'tt.np_communication_id',
            'tt.id',
            'tt.name',
            'ttm.status AS status',
            'tt.icon_url',
            'tt.platform',
            'ttm.owners AS owners',
            'ttm.difficulty AS difficulty',
            'tt.platinum',
            'tt.gold',
            'tt.silver',
            'tt.bronze',
            'ttm.rarity_points AS rarity_points',
            'ttm.in_game_rarity_points AS in_game_rarity_points',
            'ttp.progress',
        ];

        if ($filter->isReleaseSort()) {
            $columns[] = IgdbMergedReleaseDate::sql('tt.np_communication_id') . ' AS first_release_date';
        }

        $columns = $this->searchQueryHelper->addFulltextSelectColumns(
            $columns,
            'tt.name',
            $filter->shouldApplySearch(),
            $filter->getSearch()
        );

        $conditions = $this->buildConditions($filter);
        $orderBy = $this->buildOrderByClause($filter);

        return sprintf(
            <<<'SQL'
            SELECT
                %s
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            LEFT JOIN player p ON p.online_id = :online_id
            LEFT JOIN trophy_title_player ttp ON
                ttp.np_communication_id = tt.np_communication_id
                AND ttp.progress = 100
                AND ttp.account_id = p.account_id
            WHERE
                %s
            %s
            LIMIT
                :limit OFFSET :offset
            SQL,
            implode(', ', $columns),
            $conditions,
            $orderBy
        );
    }

    private function buildConditions(GameListFilter $filter): string
    {
        $normalStatus = GameAvailabilityStatus::NORMAL->value;
        $mergedStatus = GameAvailabilityStatus::MERGED->value;

        $conditions = [
            match ($filter->getSort()) {
                GameListSort::Completion => "ttm.status = {$normalStatus}"
                    . ' AND (tt.bronze + tt.silver + tt.gold + tt.platinum) != 0',
                GameListSort::Rarity, GameListSort::Difficulty => "ttm.status = {$normalStatus}",
                default => "ttm.status != {$mergedStatus}",
            },
        ];

        $conditions = $this->searchQueryHelper->appendFulltextCondition(
            $conditions,
            $filter->shouldApplySearch(),
            'tt.name',
            $filter->getSearch()
        );

        if ($filter->shouldFilterUncompleted()) {
            $conditions[] = 'ttp.progress IS NULL';
        }

        foreach ($this->buildIgdbCondition($filter)->conditions as $igdbCondition) {
            $conditions[] = $igdbCondition;
        }

        $platformCondition = $this->buildPlatformCondition($filter);
        if ($platformCondition !== null) {
            $conditions[] = $platformCondition;
        }

        return implode(' AND ', $conditions);
    }

    private function fetchCount(GameListFilter $filter): int
    {
        $sql = $this->buildCountQuery($filter);
        $statement = $this->database->prepare($sql);
        if ($filter->shouldFilterUncompleted()) {
            $this->bindPlayer($statement, $filter);
        }
        $this->bindCommonParameters($statement, $filter, false);
        $statement->execute();

        $count = $statement->fetchColumn();

        return $count === false ? 0 : (int) $count;
    }

    private function buildOrderByClause(GameListFilter $filter): string
    {
        return match ($filter->getSort()) {
            GameListSort::Completion => 'ORDER BY difficulty DESC, owners DESC, `name`',
            GameListSort::Name => 'ORDER BY `name`, tt.id',
            GameListSort::Owners => 'ORDER BY owners DESC, `name`',
            GameListSort::Rarity => 'ORDER BY rarity_points DESC, owners DESC, `name`',
            GameListSort::Difficulty => 'ORDER BY in_game_rarity_points DESC, owners DESC, `name`',
            // Same day: by platform, PS3 to PSVR2 (oldest first) or PSVR2 to PS3 (newest first).
            GameListSort::ReleaseNewest => 'ORDER BY first_release_date IS NULL, first_release_date DESC, '
                . PlatformSql::releaseOrderRank(latest: true) . ' DESC, `name`, tt.id',
            GameListSort::ReleaseOldest => 'ORDER BY first_release_date IS NULL, first_release_date, '
                . PlatformSql::releaseOrderRank() . ', `name`, tt.id',
            GameListSort::Search => 'ORDER BY exact_match DESC, prefix_match DESC, score DESC, `name`, tt.id',
            default => 'ORDER BY id DESC',
        };
    }

    private function buildPlatformCondition(GameListFilter $filter): ?string
    {
        if (!$filter->hasPlatformFilters()) {
            return null;
        }

        return PlatformSql::buildOrExpression($filter->getSelectedPlatforms());
    }
}
