<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Igdb\IgdbGameInfoService;
use RuntimeException;

readonly class GameHeaderService
{
    public function __construct(
        private PDO $database,
        private PsnpPlusClient $psnpPlusClient = new PsnpPlusClient(allowRemoteFetch: false),
        private ?IgdbGameInfoService $igdbGameInfoService = null,
    ) {
    }

    #[\NoDiscard]
    public function buildHeaderData(GameDetails $game): GameHeaderData
    {
        return new GameHeaderData(
            parentGame: $game->status === GameAvailabilityStatus::MERGED && $game->parentNpCommunicationId !== null
                ? $this->findParentGame($game->parentNpCommunicationId)
                : null,
            stacks: MergeNpCommunicationId::matches($game->npCommunicationId)
                ? $this->fetchStacks($game->npCommunicationId)
                : [],
            replacements: $this->fetchReplacements($game->obsoleteGameIds),
            replacedGames: $this->fetchReplacedGames($game->id),
            unobtainableTrophyCount: $this->countUnobtainableTrophies($game->npCommunicationId),
            psnpPlusNote: $this->findPsnpPlusNote($game),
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
        return $this->fetchGames(
            $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? "INSTR(',' || REPLACE(ttm.obsolete_ids, ' ', '') || ',', ',' || ? || ',') > 0"
                : 'CAST(? AS UNSIGNED) MEMBER OF (ttm.obsolete_ids_json)',
            [$gameId]
        );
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

    private function findPsnpPlusNote(GameDetails $game): ?string
    {
        $psnprofilesId = $game->psnprofilesId;
        if ($psnprofilesId !== null) {
            $note = $this->getPsnpPlusNote($psnprofilesId);
            if ($note !== null) {
                return $this->formatPsnpPlusNote($note);
            }
        }

        if ($game->parentNpCommunicationId !== null) {
            $parentPsnprofilesId = $this->findPsnprofilesId($game->parentNpCommunicationId);
            if ($parentPsnprofilesId !== null && $parentPsnprofilesId !== $psnprofilesId) {
                $note = $this->getPsnpPlusNote($parentPsnprofilesId);
                if ($note !== null) {
                    return $this->formatPsnpPlusNote($note);
                }
            }
        }

        if (MergeNpCommunicationId::matches($game->npCommunicationId)) {
            $childPsnprofilesIds = $this->findChildPsnprofilesIds($game->npCommunicationId);
            foreach ($childPsnprofilesIds as $childPsnprofilesId) {
                $note = $this->getPsnpPlusNote($childPsnprofilesId);
                if ($note !== null) {
                    return $this->formatPsnpPlusNote($note);
                }
            }
        }

        return null;
    }

    private function findPsnprofilesId(string $npCommunicationId): ?int
    {
        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                psnprofiles_id
            FROM
                trophy_title_meta
            WHERE
                np_communication_id = :np_communication_id
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $psnprofilesId = $query->fetchColumn();

        if ($psnprofilesId === false) {
            return null;
        }

        $stringValue = (string) $psnprofilesId;

        return ctype_digit($stringValue) ? (int) $stringValue : null;
    }

    /**
     * @return int[]
     */
    private function findChildPsnprofilesIds(string $parentNpCommunicationId): array
    {
        $query = $this->database->prepare(
            sprintf(
                <<<'SQL'
                SELECT
                    psnprofiles_id
                FROM
                    trophy_title_meta
                WHERE
                    parent_np_communication_id = :parent_np_communication_id
                    AND psnprofiles_id IS NOT NULL
                ORDER BY
                    %s,
                    region,
                    psnprofiles_id
                SQL,
                GameRegion::sqlSortCaseExpression('region')
            )
        );
        $query->bindValue(':parent_np_communication_id', $parentNpCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $rows = $query->fetchAll(PDO::FETCH_COLUMN);

        return $rows
            |> (fn (array $rows): array => array_map(strval(...), $rows))
            |> (fn (array $rows): array => array_filter(
                $rows,
                static fn (string $value): bool => $value !== '' && ctype_digit($value),
            ))
            |> (fn (array $rows): array => array_map(intval(...), $rows))
            |> array_unique(...)
            |> array_values(...);
    }

    private function getPsnpPlusNote(int $psnprofilesId): ?string
    {
        try {
            return $this->psnpPlusClient->getNote($psnprofilesId);
        } catch (RuntimeException) {
            return null;
        }
    }

    private function formatPsnpPlusNote(string $note): string
    {
        $pattern = '/\[(?<text>[^\]]+)]\((?<url>[^)]+)\)/';

        $offset = 0;
        $formatted = '';

        while (preg_match($pattern, $note, $matches, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $matchText = $matches[0][0];
            $matchPosition = $matches[0][1];

            $formatted .= substr($note, $offset, $matchPosition - $offset) |> Html::escape(...);

            $url = trim($matches['url'][0]);
            $linkText = $matches['text'][0];
            $scheme = \Uri\WhatWg\Url::parse($url)?->getScheme();

            if ($scheme === 'http' || $scheme === 'https') {
                $formatted .= sprintf(
                    '<a href="%s" target="_blank" rel="noopener">%s</a>',
                    Html::escape($url),
                    Html::escape($linkText)
                );
            } else {
                $formatted .= Html::escape($matchText);
            }

            $offset = $matchPosition + strlen($matchText);
        }

        $formatted .= substr($note, $offset) |> Html::escape(...);

        return $formatted;
    }
}
