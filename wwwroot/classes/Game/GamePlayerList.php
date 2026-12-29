<?php

declare(strict_types=1);

namespace PSN100\Game;

use PSN100\RouteName;

/**
 * The lists of a game's players. The game's leaderboard and its page with recent players have two each.
 */
enum GamePlayerList
{
    case Progress;
    case Fastest;
    case Recent;
    case Completed;

    /**
     * The lists to choose between on a page, the one that it opens with first.
     *
     * @return non-empty-list<self>
     */
    public static function onPage(RouteName $page): array
    {
        return $page === RouteName::GameLeaderboard
            ? [self::Progress, self::Fastest]
            : [self::Recent, self::Completed];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[\NoDiscard]
    public static function fromQuery(RouteName $page, array $query): self
    {
        $lists = self::onPage($page);

        foreach ($lists as $list) {
            foreach ($list->getQuery() as $name => $value) {
                if (($query[$name] ?? null) === $value) {
                    return $list;
                }
            }
        }

        return $lists[0];
    }

    /**
     * What chooses the list in the address of its page. Nothing for the list that the page opens with.
     *
     * @return array<string, string>
     */
    public function getQuery(): array
    {
        return match ($this) {
            self::Progress, self::Recent => [],
            self::Fastest => ['sort' => 'fastest'],
            self::Completed => ['show' => 'completed'],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Progress => 'Progress',
            self::Fastest => 'Fastest 100%',
            self::Recent => 'All players',
            self::Completed => 'Latest 100%',
        };
    }

    /**
     * Whether it only has players who have earned every trophy, with the date of the last one.
     */
    public function isOfCompleted(): bool
    {
        return $this === self::Fastest || $this === self::Completed;
    }

    /**
     * Whether it ranks all players of the game. The others only have the latest ones.
     */
    public function isRanking(): bool
    {
        return $this === self::Progress || $this === self::Fastest;
    }
}
