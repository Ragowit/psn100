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
    private const int PAGE_SIZE = 40;

    public function __construct(
        private PDO $database,
        private SearchQueryHelper $searchQueryHelper
    ) {
    }

    /**
     * The name of a player with the right capital letters. Null for the players whose trophies the pages don't show.
     */
    public function resolvePlayer(?string $onlineId): ?string
    {
        if ($onlineId === null || !PsnOnlineIdValidator::isValidOnlineId($onlineId)) {
            return null;
        }

        $query = $this->database->prepare('SELECT online_id, status FROM player WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
        $player = $query->fetch(PDO::FETCH_ASSOC);

        return is_array($player) && !PlayerStatus::fromValue((int) $player['status'])->isRestricted()
            ? (string) $player['online_id']
            : null;
    }

    /**
     * Counting separately lets MySQL stop reading the list as soon as the page is full.
     */
    #[\NoDiscard]
    public function createPaginator(GameListFilter $filter, int $requestedPage): Paginator
    {
        $statement = $this->database->prepare($this->buildCountQuery($filter));
        if ($filter->uncompleted) {
            $this->bindPlayer($statement, $filter);
        }
        $this->bindCommonParameters($statement, $filter, false);
        $statement->execute();

        return new Paginator($requestedPage, (int) $statement->fetchColumn(), self::PAGE_SIZE);
    }

    /**
     * @return list<GameListItem>
     */
    public function getGames(GameListFilter $filter, Paginator $paginator): array
    {
        $statement = $this->database->prepare($this->buildListQuery($filter));
        $this->bindPlayer($statement, $filter);
        $this->bindCommonParameters($statement, $filter, true);
        $statement->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $statement->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> $games */
        $games = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map(GameListItem::fromRow(...), $games);
    }

    private function bindPlayer(PDOStatement $statement, GameListFilter $filter): void
    {
        $statement->bindValue(':online_id', $filter->player ?? '', PDO::PARAM_STR);
    }

    private function bindCommonParameters(PDOStatement $statement, GameListFilter $filter, bool $bindPrefix): void
    {
        if ($filter->search !== '') {
            $this->searchQueryHelper->bindSearchParameters($statement, $filter->search, $bindPrefix);
        }

        $this->buildIgdbCondition($filter)->bind($statement);
    }

    private function buildIgdbCondition(GameListFilter $filter): IgdbGameListCondition
    {
        return IgdbGameListCondition::build($filter->igdb, 'tt.np_communication_id');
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

        if ($filter->uncompleted) {
            $joins .= ' LEFT JOIN player p ON p.online_id = :online_id'
                . ' LEFT JOIN trophy_title_player ttp ON ttp.np_communication_id = ttm.np_communication_id'
                . ' AND ttp.progress = 100 AND ttp.account_id = p.account_id';
        }

        return "SELECT COUNT(*) FROM trophy_title_meta ttm{$joins} WHERE {$conditions}";
    }

    private function buildListQuery(GameListFilter $filter): string
    {
        $columns = [GameListItem::COLUMNS, 'ttp.progress'];

        if ($filter->sort->isByRelease()) {
            $columns[] = IgdbMergedReleaseDate::sql('tt.np_communication_id') . ' AS first_release_date';
        }

        $columns = $this->searchQueryHelper->addFulltextSelectColumns(
            $columns,
            'tt.name',
            $filter->search !== '',
            $filter->search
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
            match ($filter->sort) {
                GameListSort::Completion => "ttm.status = {$normalStatus}"
                    . ' AND (tt.bronze + tt.silver + tt.gold + tt.platinum) != 0',
                GameListSort::Rarity, GameListSort::Difficulty => "ttm.status = {$normalStatus}",
                default => "ttm.status != {$mergedStatus}",
            },
        ];

        $conditions = $this->searchQueryHelper->appendFulltextCondition(
            $conditions,
            $filter->search !== '',
            'tt.name',
            $filter->search
        );

        if ($filter->uncompleted) {
            $conditions[] = 'ttp.progress IS NULL';
        }

        foreach ($this->buildIgdbCondition($filter)->conditions as $igdbCondition) {
            $conditions[] = $igdbCondition;
        }

        $conditions[] = $filter->platforms->toSql();

        return implode(' AND ', $conditions);
    }

    /**
     * Games that are otherwise the same are ordered by their ids, so that each of them is on one page only.
     */
    private function buildOrderByClause(GameListFilter $filter): string
    {
        return match ($filter->sort) {
            GameListSort::Completion => 'ORDER BY ttm.difficulty DESC, ttm.owners DESC, tt.name, tt.id',
            GameListSort::Name => 'ORDER BY tt.name, tt.id',
            GameListSort::Owners => 'ORDER BY ttm.owners DESC, tt.name, tt.id',
            GameListSort::Rarity => 'ORDER BY ttm.rarity_points DESC, ttm.owners DESC, tt.name, tt.id',
            GameListSort::Difficulty => 'ORDER BY ttm.in_game_rarity_points DESC, ttm.owners DESC, tt.name, tt.id',
            // Same day: by platform, PS3 to PSVR2 (oldest first) or PSVR2 to PS3 (newest first).
            GameListSort::ReleaseNewest => 'ORDER BY first_release_date IS NULL, first_release_date DESC, '
                . PlatformSql::releaseOrderRank(latest: true) . ' DESC, tt.name, tt.id',
            GameListSort::ReleaseOldest => 'ORDER BY first_release_date IS NULL, first_release_date, '
                . PlatformSql::releaseOrderRank() . ', tt.name, tt.id',
            GameListSort::Search => 'ORDER BY exact_match DESC, prefix_match DESC, score DESC, tt.name, tt.id',
            GameListSort::Added => 'ORDER BY tt.id DESC',
        };
    }
}
