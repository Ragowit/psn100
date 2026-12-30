<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use Random\Randomizer;

/**
 * Picks games for a player who doesn't know what to play.
 */
final readonly class PlayerRandomGamesService
{
    public function __construct(
        private PDO $database,
        private Randomizer $randomizer = new Randomizer(),
    ) {
    }

    /**
     * Games that the player hasn't completed. There are none for the players whose trophies the pages don't show.
     *
     * @return list<GameListItem>
     */
    public function getRandomGames(Player $player, PlatformFilter $platforms, int $limit = 8): array
    {
        if ($player->status->isRestricted()) {
            return [];
        }

        $ids = array_slice($this->randomizer->shuffleArray($this->findIds($player, $platforms)), 0, $limit);

        return $ids === [] ? [] : $this->getGames($ids);
    }

    /**
     * The player's completed games are read once as an anti-join, so the cost does not grow with one
     * trophy_title_player lookup per game in the catalog.
     *
     * @return list<int>
     */
    private function findIds(Player $player, PlatformFilter $platforms): array
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;

        $query = $this->database->prepare(
            <<<SQL
            SELECT tt.id
            FROM trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE ttm.status = {$normalGameStatus}
                AND {$platforms->toSql()}
                AND NOT EXISTS (
                    SELECT 1
                    FROM trophy_title_player completed
                    WHERE completed.account_id = :account_id
                        AND completed.progress = 100
                        AND completed.np_communication_id = tt.np_communication_id
                )
            SQL
        );
        $query->bindValue(':account_id', $player->accountId, PDO::PARAM_INT);
        $query->execute();

        return array_map(intval(...), array_values($query->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @param non-empty-list<int> $ids
     * @return list<GameListItem> in a random order
     */
    private function getGames(array $ids): array
    {
        $columns = GameListItem::COLUMNS;
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        $query = $this->database->prepare(
            <<<SQL
            SELECT {$columns}
            FROM trophy_title tt
            JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE tt.id IN ({$placeholders})
            SQL
        );
        $query->execute($ids);

        /** @var list<array<string, mixed>> $rows */
        $rows = $this->randomizer->shuffleArray($query->fetchAll(PDO::FETCH_ASSOC));

        return array_map(GameListItem::fromRow(...), $rows);
    }
}
