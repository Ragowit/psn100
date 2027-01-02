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

    public function __construct(private PDO $database)
    {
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
        $this->bindCommonParameters($statement, $filter);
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
        $this->bindCommonParameters($statement, $filter);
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

    private function bindCommonParameters(PDOStatement $statement, GameListFilter $filter): void
    {
        new GameSearch($filter->search)->bind($statement);
        IgdbGameListCondition::build($filter->igdb)->bind($statement);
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

    private function buildCountQuery(GameListFilter $filter): string
    {
        $conditions = $this->buildConditions($filter);

        return "SELECT COUNT(*) FROM {$this->buildTables($filter, $conditions)} WHERE {$conditions}";
    }

    /**
     * Finds the games of the page first, so that the names, the pictures and the player's progress are only read for
     * those, and not for every game that comes before them.
     */
    private function buildListQuery(GameListFilter $filter): string
    {
        $columns = GameListItem::COLUMNS . ', ttp.progress';
        $pageColumns = 'ttm.np_communication_id';

        if ($filter->sort->isByRelease()) {
            $columns .= ', page.first_release_date';
            $pageColumns .= ', ' . IgdbMergedReleaseDate::sql('ttm.np_communication_id') . ' AS first_release_date';
        }

        $conditions = $this->buildConditions($filter);
        $orderBy = $this->buildOrderByClause($filter);

        return <<<SQL
            SELECT
                {$columns}
            FROM (
                SELECT
                    {$pageColumns}
                FROM
                    {$this->buildTables($filter, $conditions . $orderBy)}
                WHERE
                    {$conditions}
                {$orderBy}
                LIMIT
                    :limit OFFSET :offset
            ) page
            JOIN trophy_title tt ON tt.np_communication_id = page.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = page.np_communication_id
            LEFT JOIN player p ON p.online_id = :online_id
            LEFT JOIN trophy_title_player ttp ON
                ttp.np_communication_id = page.np_communication_id
                AND ttp.account_id = p.account_id
            {$orderBy}
            SQL;
    }

    /**
     * Only joins the tables that the SQL uses. The unfiltered list is then counted straight from an index on
     * trophy_title_meta, whose foreign key guarantees that the title exists.
     */
    private function buildTables(GameListFilter $filter, string $sql): string
    {
        $tables = 'trophy_title_meta ttm';

        if (preg_match('/\btt\./', $sql) === 1) {
            $tables .= ' JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id';
        }

        if (!$filter->igdb->isEmpty()) {
            $tables .= ' JOIN igdb_link il ON il.np_communication_id = ttm.np_communication_id';
        }

        if ($filter->uncompleted) {
            $tables .= ' LEFT JOIN player p ON p.online_id = :online_id'
                . ' LEFT JOIN trophy_title_player ttp ON ttp.np_communication_id = ttm.np_communication_id'
                . ' AND ttp.progress = 100 AND ttp.account_id = p.account_id';
        }

        return $tables;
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
            new GameSearch($filter->search)->condition,
        ];

        if ($filter->uncompleted) {
            $conditions[] = 'ttp.progress IS NULL';
        }

        array_push($conditions, ...IgdbGameListCondition::build($filter->igdb)->conditions);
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
            GameListSort::Search => 'ORDER BY ' . new GameSearch($filter->search)->order . ', tt.name, tt.id',
            GameListSort::Added => 'ORDER BY tt.id DESC',
        };
    }
}
