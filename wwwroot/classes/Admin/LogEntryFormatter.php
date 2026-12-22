<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PDOException;
use PSN100\Html;
use PSN100\PlayerUrlBuilder;
use PSN100\Utility;

final class LogEntryFormatter
{
    /**
     * @var array<int, array{id: int, name: string}|null>
     */
    private array $gameCacheById = [];

    /**
     * @var array<string, array{id: int, name: string}|null>
     */
    private array $gameCacheByNpId = [];

    public function __construct(
        private readonly PDO $database,
        private readonly Utility $utility,
    ) {
    }

    #[\NoDiscard]
    public function format(string $message): string
    {
        return [
            $this->formatTrophyHistoryMessage(...),
            $this->formatSetVersionMessage(...),
            $this->formatNewTrophiesAddedMessage(...),
            $this->formatSonyIssuesMessage(...),
        ]
            |> (fn (array $formatters): array => array_map(
                static fn (\Closure $formatter): ?string => $formatter($message),
                $formatters
            ))
            |> (fn (array $results): ?string => array_find(
                $results,
                static fn (?string $formatted): bool => $formatted !== null
            ))
            ?? $this->escape($message);
    }

    private function formatTrophyHistoryMessage(string $message): ?string
    {
        if (
            preg_match(
                '/^(Recorded new trophy_title_history entry \d+ for trophy_title\\.id )(\d+)(.*)$/',
                $message,
                $matches
            ) !== 1
        ) {
            return null;
        }

        $prefix = $matches[1];
        $gameIdText = $matches[2];
        $suffix = $matches[3];

        $gameId = (int) $gameIdText;
        $game = $this->fetchGameById($gameId);

        if ($game === null) {
            return $this->escape($message);
        }

        $link = $this->buildGameHistoryLink($game, $gameIdText);

        return $this->escape($prefix) . $link . $this->escape($suffix);
    }

    private function formatSetVersionMessage(string $message): ?string
    {
        if (
            preg_match(
                '/^SET VERSION for (.+)\s*\.\s*([A-Z0-9_]+),\s*([^,]+),\s*(.+)$/',
                $message,
                $matches,
                PREG_OFFSET_CAPTURE
            ) !== 1
        ) {
            return null;
        }

        $npCommunicationId = $matches[2][0];
        $npPosition = $matches[2][1];
        $groupId = $matches[3][0];
        $groupPosition = $matches[3][1];

        $prefix = substr($message, 0, $npPosition);
        $between = substr(
            $message,
            $npPosition + strlen($npCommunicationId),
            $groupPosition - ($npPosition + strlen($npCommunicationId))
        );
        $suffix = substr($message, $groupPosition + strlen($groupId));

        $game = $this->fetchGameByNpCommunicationId($npCommunicationId);

        if ($game === null) {
            return $this->escape($message);
        }

        $npLink = $this->buildGameLink($game, $npCommunicationId);
        $groupLink = $this->buildGroupLink($game, $groupId);

        return $this->escape($prefix) . $npLink . $this->escape($between) . $groupLink . $this->escape($suffix);
    }

    private function formatNewTrophiesAddedMessage(string $message): ?string
    {
        if (
            preg_match(
                '/^New trophies added for (.+)\s*\.\s*([A-Z0-9_]+),\s*([^,]+),\s*(.+)$/',
                $message,
                $matches,
                PREG_OFFSET_CAPTURE
            ) !== 1
        ) {
            return null;
        }

        $npCommunicationId = $matches[2][0];
        $npPosition = $matches[2][1];
        $groupId = $matches[3][0];
        $groupPosition = $matches[3][1];

        $prefix = substr($message, 0, $npPosition);
        $between = substr(
            $message,
            $npPosition + strlen($npCommunicationId),
            $groupPosition - ($npPosition + strlen($npCommunicationId))
        );
        $suffix = substr($message, $groupPosition + strlen($groupId));

        $game = $this->fetchGameByNpCommunicationId($npCommunicationId);

        if ($game === null) {
            return $this->escape($message);
        }

        $npLink = $this->buildGameLink($game, $npCommunicationId);
        $groupLink = $this->buildGroupLink($game, $groupId);

        return $this->escape($prefix) . $npLink . $this->escape($between) . $groupLink . $this->escape($suffix);
    }

    private function formatSonyIssuesMessage(string $message): ?string
    {
        if (preg_match('/^(Sony issues with )(.+?)(( \(\d+\)\.)$)/', $message, $matches, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $prefix = $matches[1][0];
        $onlineId = $matches[2][0];
        $suffix = $matches[3][0];

        $link = $this->buildPlayerLink($onlineId);

        return $this->escape($prefix) . $link . $this->escape($suffix);
    }

    /**
     * @param array{id: int|string, name?: string} $game
     */
    private function buildGameHistoryLink(array $game, string $displayText): string
    {
        return $this->buildAnchor($this->buildGamePath($game, '/game-history/'), $displayText);
    }

    /**
     * @param array{id: int|string, name?: string} $game
     */
    private function buildGameLink(array $game, string $displayText): string
    {
        return $this->buildAnchor($this->buildGamePath($game, '/game/'), $displayText);
    }

    /**
     * @param array{id: int|string, name?: string} $game
     */
    private function buildGroupLink(array $game, string $groupId): string
    {
        $path = $this->buildGamePath($game, '/game/');
        $url = \Uri\Rfc3986\Uri::parse($path)
            ?->withFragment(rawurlencode($groupId))
            ->toRawString()
            ?? $path . '#' . rawurlencode($groupId);

        return $this->buildAnchor($url, $groupId);
    }

    /**
     * @param array{id: int|string, name?: string} $game
     */
    private function buildGamePath(array $game, string $prefix): string
    {
        $slug = $this->createSlug($game['name'] ?? '');
        $path = $prefix . $game['id'];

        if ($slug !== '') {
            $path .= '-' . $slug;
        }

        return \Uri\Rfc3986\Uri::parse($path)?->toRawString() ?? $path;
    }

    private function buildPlayerLink(string $onlineId): string
    {
        return $this->buildAnchor(PlayerUrlBuilder::playerPath($onlineId), $onlineId);
    }

    private function buildAnchor(string $url, string $displayText): string
    {
        return sprintf(
            '<a href="%s">%s</a>',
            Html::escape($url),
            Html::escape($displayText)
        );
    }

    private function escape(string $text): string
    {
        return Html::escape($text);
    }

    private function createSlug(?string $name): string
    {
        $slug = $this->utility->slugify($name);

        return $slug;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function fetchGameById(int $gameId): ?array
    {
        if (array_key_exists($gameId, $this->gameCacheById)) {
            return $this->gameCacheById[$gameId];
        }

        try {
            $statement = $this->database->prepare('SELECT id, name FROM trophy_title WHERE id = :id');
        } catch (PDOException $exception) {
            $this->gameCacheById[$gameId] = null;

            return null;
        }

        $statement->bindValue(':id', $gameId, PDO::PARAM_INT);

        try {
            $statement->execute();
            $row = $statement->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            $this->gameCacheById[$gameId] = null;

            return null;
        }

        if (!is_array($row)) {
            $this->gameCacheById[$gameId] = null;

            return null;
        }

        $game = [
            'id' => isset($row['id']) ? (int) $row['id'] : $gameId,
            'name' => isset($row['name']) ? (string) $row['name'] : '',
        ];

        $this->gameCacheById[$gameId] = $game;

        return $game;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function fetchGameByNpCommunicationId(string $npCommunicationId): ?array
    {
        if (array_key_exists($npCommunicationId, $this->gameCacheByNpId)) {
            return $this->gameCacheByNpId[$npCommunicationId];
        }

        try {
            $statement = $this->database->prepare(
                'SELECT id, name FROM trophy_title WHERE np_communication_id = :np LIMIT 1'
            );
        } catch (PDOException $exception) {
            $this->gameCacheByNpId[$npCommunicationId] = null;

            return null;
        }

        $statement->bindValue(':np', $npCommunicationId, PDO::PARAM_STR);

        try {
            $statement->execute();
            $row = $statement->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $exception) {
            $this->gameCacheByNpId[$npCommunicationId] = null;

            return null;
        }

        if (!is_array($row)) {
            $this->gameCacheByNpId[$npCommunicationId] = null;

            return null;
        }

        $gameId = isset($row['id']) ? (int) $row['id'] : 0;

        if ($gameId <= 0) {
            $this->gameCacheByNpId[$npCommunicationId] = null;

            return null;
        }

        $game = [
            'id' => $gameId,
            'name' => isset($row['name']) ? (string) $row['name'] : '',
        ];

        $this->gameCacheByNpId[$npCommunicationId] = $game;
        $this->gameCacheById[$gameId] = $game;

        return $game;
    }
}
