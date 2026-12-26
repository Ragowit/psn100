<?php

declare(strict_types=1);

use PSN100\PlayerRouteView;
use PSN100\RouteName;

require_once __DIR__ . '/TestCase.php';

final class RobotsTxtTest extends TestCase
{
    public function testOnlyExpensivePlayerSubpagesAndPlayerVariantsAreDisallowed(): void
    {
        $playerSubpages = array_map(
            static fn(PlayerRouteView $view): string => '/player/*/' . $view->value,
            [PlayerRouteView::Advisor, PlayerRouteView::Log, PlayerRouteView::Random, PlayerRouteView::Report]
        );
        $playerVariants = array_map(
            static fn(RouteName $route): string => '/' . $route->value . '/*/',
            [
                RouteName::Game,
                RouteName::GameHistory,
                RouteName::GameLeaderboard,
                RouteName::GameRecentPlayers,
                RouteName::Trophy,
            ]
        );

        $this->assertSame([...$playerSubpages, ...$playerVariants], $this->disallowedPatterns());
        $this->assertSame(1, preg_match_all('/^User-agent: \*$/m', $this->robotsTxt()));
    }

    public function testPagesWithoutAPlayerNameMayBeCrawled(): void
    {
        $allowed = [
            '/',
            '/game',
            '/game?page=2',
            '/game/1-astro-bot',
            '/game-history/1-astro-bot',
            '/game-leaderboard/1-astro-bot?page=2',
            '/game-recent-players/1-astro-bot',
            '/leaderboard/trophy',
            '/player/Ragowit',
            '/player/Ragowit/timeline',
            '/trophy/1-first-steps',
        ];
        foreach ($allowed as $path) {
            $this->assertFalse($this->isDisallowed($path), $path . ' should be crawlable');
        }

        $disallowed = [
            '/game/1-astro-bot/Ragowit',
            '/game-history/1-astro-bot/Ragowit',
            '/game-leaderboard/1-astro-bot/Ragowit?page=2',
            '/game-recent-players/1-astro-bot/Ragowit',
            '/trophy/1-first-steps/Ragowit',
        ];
        foreach ($disallowed as $path) {
            $this->assertTrue($this->isDisallowed($path), $path . ' should not be crawlable');
        }
    }

    private function isDisallowed(string $path): bool
    {
        // RFC 9309: a pattern matches from the start of the path and * matches any characters.
        return array_any(
            $this->disallowedPatterns(),
            static fn(string $pattern): bool
                => preg_match('~^' . str_replace('\*', '.*', preg_quote($pattern, '~')) . '~', $path) === 1
        );
    }

    /** @return list<string> */
    private function disallowedPatterns(): array
    {
        preg_match_all('/^Disallow: (.*)$/m', $this->robotsTxt(), $matches);

        return $matches[1];
    }

    private function robotsTxt(): string
    {
        return (string) file_get_contents(__DIR__ . '/../wwwroot/robots.txt');
    }
}
