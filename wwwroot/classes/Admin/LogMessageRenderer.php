<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Html;
use PSN100\RouteName;

/**
 * Turns the messages in the log into HTML, with links to the games, trophies and players that they mention.
 */
final readonly class LogMessageRenderer
{
    private const string MENTION = <<<'REGEX'
        ~\b(?:
            (?<np>NPWR\d{5}_\d{2}|MERGE_\d{6})(?:,\ (?<group>default|\d{3})(?=,))?
            | (?<=trophy_title\.id\ )(?<history>\d+)
            | (?<=game\ with\ id\ )(?<game>\d+)
            | (?<=\(trophy\ )(?<trophy>\d+)
            | (?!player\ )(?<player>[A-Za-z][\w-]{2,15})(?=
                \ \(\d{10,20}\)
                | \ had\ data\ from
                | \ in\ the\ entry\ for
                | \ because\ trophy\ title
                | \ failed\ and\ starts\ over
            )
        )~x
        REGEX;

    public function __construct(private PDO $database)
    {
    }

    /**
     * @param list<string> $messages
     * @return list<string>
     */
    public function render(array $messages): array
    {
        $gameIds = $this->findGameIds($messages);

        // No mention has anything in it that is escaped.
        return array_map(
            static fn (string $message): string => (string) preg_replace_callback(
                self::MENTION,
                static fn (array $mention): string => self::link($mention, $gameIds),
                Html::escape($message),
                flags: PREG_UNMATCHED_AS_NULL
            ),
            $messages
        );
    }

    /**
     * @param array<?string> $mention
     * @param array<string, int> $gameIds
     */
    private static function link(array $mention, array $gameIds): string
    {
        $text = (string) $mention[0];

        if ($mention['np'] === null) {
            return self::createLink(match (true) {
                $mention['history'] !== null => RouteName::GameHistory->getPath($text),
                $mention['game'] !== null => RouteName::Game->getPath($text),
                $mention['trophy'] !== null => RouteName::Trophy->getPath($text),
                default => RouteName::Player->getPath($text),
            }, $text);
        }

        $gameId = $gameIds[$mention['np']] ?? null;

        // It can have been deleted.
        if ($gameId === null) {
            return $text;
        }

        $path = RouteName::Game->getPath((string) $gameId);
        $link = self::createLink($path, $mention['np']);

        return $mention['group'] === null
            ? $link
            : $link . ', ' . self::createLink("{$path}#{$mention['group']}", $mention['group']);
    }

    private static function createLink(string $url, string $text): string
    {
        return sprintf('<a href="%s">%s</a>', Html::escape($url), Html::escape($text));
    }

    /**
     * @param list<string> $messages
     * @return array<string, int> by NP communication ID
     */
    private function findGameIds(array $messages): array
    {
        preg_match_all(self::MENTION, implode("\n", $messages), $mentions, PREG_UNMATCHED_AS_NULL);
        $npCommunicationIds = array_values(array_unique(array_filter($mentions['np'])));

        if ($npCommunicationIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($npCommunicationIds), '?'));
        $query = $this->database->prepare(
            "SELECT np_communication_id, id FROM trophy_title WHERE np_communication_id IN ({$placeholders})"
        );
        $query->execute($npCommunicationIds);

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
