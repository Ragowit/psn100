<?php

declare(strict_types=1);

namespace PSN100;

enum RouteName: string
{
    case About = 'about';
    case Avatar = 'avatar';
    case Changelog = 'changelog';
    case Game = 'game';
    case GameHistory = 'game-history';
    case GameIgdb = 'game-igdb';
    case GameLeaderboard = 'game-leaderboard';
    case GameRecentPlayers = 'game-recent-players';
    case Leaderboard = 'leaderboard';
    case Player = 'player';
    case Privacy = 'privacy';
    case Trophy = 'trophy';

    /**
     * The address of a page, such as /game/123-game-name/PlayerName. A segment without a value is left out.
     */
    #[\NoDiscard]
    public function getPath(?string ...$segments): string
    {
        $path = '/' . $this->value;

        foreach ($segments as $segment) {
            if ($segment !== null && $segment !== '') {
                $path .= '/' . rawurlencode($segment);
            }
        }

        return $path;
    }
}
