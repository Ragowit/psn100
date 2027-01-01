<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Igdb\IgdbGameInfoService;
use PSN100\PsnpPlus\PsnpPlusNotes;

final readonly class GameHeaderService
{
    public function __construct(private PDO $database, private ?IgdbGameInfoService $igdbGameInfoService = null)
    {
    }

    #[\NoDiscard]
    public function buildHeaderData(GameDetails $game): GameHeaderData
    {
        $stacks = MergeNpCommunicationId::matches($game->npCommunicationId)
            ? $this->fetchStacks($game->npCommunicationId)
            : [];

        return new GameHeaderData(
            parentGame: $game->status === GameAvailabilityStatus::MERGED && $game->parentNpCommunicationId !== null
                ? $this->findParentGame($game->parentNpCommunicationId)
                : null,
            stacks: $stacks,
            replacements: $this->fetchReplacements($game->obsoleteGameIds),
            replacedGames: $this->fetchReplacedGames($game->id),
            unobtainableTrophyCount: $this->countUnobtainableTrophies($game->npCommunicationId),
            psnpPlusNotes: new PsnpPlusNotes($this->database)->find($game, $stacks),
            igdbGameInfo: $this->igdbGameInfoService?->findForTrophyTitle(
                $game->npCommunicationId,
                $game->parentNpCommunicationId,
                $game->platform
            ),
        );
    }

    private function findParentGame(string $npCommunicationId): ?Game
    {
        return array_first($this->fetchGames('tt.np_communication_id = ?', [$npCommunicationId]));
    }

    /**
     * @return list<Game>
     */
    private function fetchStacks(string $npCommunicationId): array
    {
        return $this->fetchGames('ttm.parent_np_communication_id = ?', [$npCommunicationId]);
    }

    /**
     * @return list<Game>
     */
    private function fetchReplacedGames(int $gameId): array
    {
        return $this->fetchGames('CAST(? AS UNSIGNED) MEMBER OF (ttm.obsolete_ids_json)', [$gameId]);
    }

    /**
     * @param list<int> $gameIds
     * @return list<Game> in the order of the ids
     */
    private function fetchReplacements(array $gameIds): array
    {
        if ($gameIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($gameIds), '?'));
        $games = $this->fetchGames("tt.id IN ({$placeholders})", $gameIds);
        usort($games, static fn (Game $first, Game $second): int => array_search($first->id, $gameIds, true)
            <=> array_search($second->id, $gameIds, true));

        return $games;
    }

    /**
     * @param list<int|string> $parameters
     * @return list<Game>
     */
    private function fetchGames(string $condition, array $parameters): array
    {
        $columns = Game::COLUMNS;
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                {$columns}
            FROM
                trophy_title tt
                JOIN trophy_title_meta ttm ON ttm.np_communication_id = tt.np_communication_id
            WHERE
                {$condition}
            ORDER BY
                tt.name,
                tt.platform,
                ttm.region,
                tt.id
            SQL
        );

        foreach ($parameters as $index => $parameter) {
            $query->bindValue($index + 1, $parameter, is_int($parameter) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }

        $query->execute();

        return array_map(Game::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
    }

    private function countUnobtainableTrophies(string $npCommunicationId): int
    {
        $unobtainableStatus = TrophyMetaStatus::Unobtainable->value;

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                COUNT(*)
            FROM
                trophy t
                JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE
                tm.status = {$unobtainableStatus}
                AND t.np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }
}
