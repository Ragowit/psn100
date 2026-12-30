<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The pages of a player. The value is the last part of the address, which the first page doesn't have.
 */
enum PlayerPage: string
{
    case Games = '';
    case Timeline = 'timeline';
    case Log = 'log';
    case TrophyAdvisor = 'advisor';
    case RandomGames = 'random';
    case Report = 'report';

    #[\NoDiscard]
    public function getTemplate(): string
    {
        return match ($this) {
            self::Games => 'player.php',
            self::Timeline => 'player_timeline.php',
            self::Log => 'player_log.php',
            self::TrophyAdvisor => 'player_advisor.php',
            self::RandomGames => 'player_random.php',
            self::Report => 'player_report.php',
        };
    }

    #[\NoDiscard]
    public function getPath(string $onlineId): string
    {
        return RouteName::Player->getPath($onlineId, $this->value);
    }
}
