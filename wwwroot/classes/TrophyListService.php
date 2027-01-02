<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;

final readonly class TrophyListService
{
    public const int PAGE_SIZE = 50;

    /**
     * Up to this offset it is faster to read trophies in rarity order and stop when the page is full.
     * Beyond it, finding every listed trophy and sorting them is faster, and takes the same time for any page.
     */
    private const int DEEP_OFFSET = 50_000;

    public function __construct(
        private PDO $database,
        private int $deepOffset = self::DEEP_OFFSET,
    ) {
    }

    /**
     * Adds up the games' totals, which only count obtainable trophies, instead of counting the trophies.
     */
    public function countTrophies(): int
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                SUM(tt.bronze + tt.silver + tt.gold + tt.platinum)
            FROM
                trophy_title_meta ttm
                JOIN trophy_title tt ON tt.np_communication_id = ttm.np_communication_id
            WHERE
                ttm.status = {$normalGameStatus}
            SQL
        );
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return list<PlayerTrophy>
     */
    public function getTrophies(Paginator $paginator): array
    {
        $obtainableStatus = TrophyMetaStatus::Obtainable->value;
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;
        $columns = Game::COLUMNS . ', ' . Trophy::COLUMNS;
        $joinOrder = $paginator->getOffset() > $this->deepOffset ? 'ttm, t, tm' : 'tm, t, ttm';

        // Find the page's trophy IDs first, so that texts and images are only read for the rows shown.
        // Many trophies share a rarity; the ID keeps their order, and thereby the pages, stable.
        $query = $this->database->prepare(
            "SELECT
                {$columns}
            FROM (
                SELECT /*+ JOIN_ORDER({$joinOrder}) */
                    tm.trophy_id
                FROM trophy_meta tm
                JOIN trophy t ON t.id = tm.trophy_id
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
                WHERE tm.status = {$obtainableStatus} AND ttm.status = {$normalGameStatus}
                ORDER BY tm.rarity_percent DESC, tm.trophy_id DESC
                LIMIT :offset, :limit
            ) page
            JOIN trophy_meta tm ON tm.trophy_id = page.trophy_id
            JOIN trophy t ON t.id = page.trophy_id
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = t.np_communication_id
            ORDER BY tm.rarity_percent DESC, tm.trophy_id DESC"
        );

        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->execute();

        return array_map(PlayerTrophy::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
    }
}
