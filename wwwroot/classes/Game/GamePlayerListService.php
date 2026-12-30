<?php

declare(strict_types=1);

namespace PSN100\Game;

use DateTimeImmutable;
use PDO;
use PDOStatement;
use PSN100\DateDurationSummary;
use PSN100\ListedPlayer;
use PSN100\Paginator;
use PSN100\PlayerListFilter;
use PSN100\PlayerStatus;
use PSN100\TrophyProgress;

/**
 * Reads the lists of a game's players. They have the 10,000 highest ranked players on the site.
 */
final readonly class GamePlayerListService
{
    private const int RANKING_PAGE_SIZE = 50;

    private const int RECENT_PLAYERS = 10;

    public function __construct(private PDO $database)
    {
    }

    /**
     * Only the rankings have more than one page.
     */
    #[\NoDiscard]
    public function createPaginator(
        GameDetails $game,
        GamePlayerList $list,
        PlayerListFilter $filter,
        int $requestedPage
    ): Paginator {
        if (!$list->isRanking()) {
            return new Paginator(1, self::RECENT_PLAYERS, self::RECENT_PLAYERS);
        }

        $query = $this->prepare('SELECT COUNT(*)' . $this->buildPlayersSql($list, $filter), $game, $filter);
        $query->execute();

        return new Paginator($requestedPage, (int) $query->fetchColumn(), self::RANKING_PAGE_SIZE);
    }

    /**
     * @return list<GamePlayerListRow>
     */
    public function getRows(
        GameDetails $game,
        GamePlayerList $list,
        PlayerListFilter $filter,
        Paginator $paginator
    ): array {
        $columns = ListedPlayer::COLUMNS;
        $order = match ($list) {
            GamePlayerList::Progress => 'ttp.progress DESC, ttp.platinum DESC, ttp.gold DESC, ttp.silver DESC,'
                . ' ttp.bronze DESC, ttp.last_updated_date',
            // Among equals, the one who did it first.
            GamePlayerList::Fastest => 'TO_SECONDS(ttp.last_trophy_date) - TO_SECONDS(ttp.first_trophy_date),'
                . ' ttp.last_trophy_date, ttp.account_id',
            GamePlayerList::Recent => 'ttp.last_updated_date DESC',
            GamePlayerList::Completed => 'ttp.last_trophy_date DESC, ttp.account_id',
        };

        $query = $this->prepare(
            <<<SQL
            SELECT
                {$columns},
                ttp.bronze,
                ttp.silver,
                ttp.gold,
                ttp.platinum,
                ttp.progress,
                ttp.last_updated_date,
                ttp.first_trophy_date,
                ttp.last_trophy_date
            {$this->buildPlayersSql($list, $filter)}
            ORDER BY
                {$order}
            LIMIT :limit OFFSET :offset
            SQL,
            $game,
            $filter
        );
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->execute();
        $rows = [];

        /** @var array<string, string|int|null> $row */
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = new GamePlayerListRow(
                ListedPlayer::fromRow($row),
                TrophyProgress::fromRow($row),
                (string) $row[$list->isOfCompleted() ? 'last_trophy_date' : 'last_updated_date'],
                $list === GamePlayerList::Fastest
                    ? $this->formatTime((string) $row['first_trophy_date'], (string) $row['last_trophy_date'])
                    : null
            );
        }

        return $rows;
    }

    private function buildPlayersSql(GamePlayerList $list, PlayerListFilter $filter): string
    {
        $conditions = [
            'ttp.np_communication_id = :np_communication_id',
            'p.status = ' . PlayerStatus::NORMAL->value,
            'r.ranking <= 10000',
        ];

        if ($list->isOfCompleted()) {
            $conditions[] = 'ttp.progress = 100';
            $conditions[] = 'ttp.first_trophy_date IS NOT NULL';
            $conditions[] = 'ttp.last_trophy_date IS NOT NULL';
        }

        if ($filter->hasCountry()) {
            $conditions[] = 'p.country = :country';
        }

        if ($filter->hasAvatar()) {
            $conditions[] = 'p.avatar_url = :avatar';
        }

        return ' FROM trophy_title_player ttp'
            . ' JOIN player p ON p.account_id = ttp.account_id'
            . ' JOIN player_ranking r ON r.account_id = ttp.account_id'
            . ' WHERE ' . implode(' AND ', $conditions);
    }

    private function prepare(string $sql, GameDetails $game, PlayerListFilter $filter): PDOStatement
    {
        $query = $this->database->prepare($sql);
        $query->bindValue(':np_communication_id', $game->npCommunicationId, PDO::PARAM_STR);

        if ($filter->hasCountry()) {
            $query->bindValue(':country', (string) $filter->getCountry(), PDO::PARAM_STR);
        }

        if ($filter->hasAvatar()) {
            $query->bindValue(':avatar', (string) $filter->getAvatar(), PDO::PARAM_STR);
        }

        return $query;
    }

    private function formatTime(string $firstTrophyDate, string $lastTrophyDate): string
    {
        return DateDurationSummary::format(
            new DateTimeImmutable($firstTrophyDate),
            new DateTimeImmutable($lastTrophyDate),
            locale: 'en'
        ) ?? '0 seconds';
    }
}
