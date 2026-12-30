<?php

declare(strict_types=1);

use PSN100\PlayerNavigationRenderer;
use PSN100\PlayerPage;

require_once __DIR__ . '/TestCase.php';

final class PlayerNavigationRendererTest extends TestCase
{
    public function testLinksToThePagesOfThePlayer(): void
    {
        $html = new PlayerNavigationRenderer()->render(PlayerPage::Report, 'player & one');
        preg_match_all('/<a class="([^"]+)" href="([^"]+)">([^<]+)<\/a>/', $html, $matches);

        $this->assertSame(
            [
                'Games' => '/player/player%20%26%20one',
                'Timeline' => '/player/player%20%26%20one/timeline',
                'Log' => '/player/player%20%26%20one/log',
                'Trophy Advisor' => '/player/player%20%26%20one/advisor',
                'Game Advisor' => '/game?sort=completion&amp;filter=true&amp;player=player%20%26%20one',
                'Random Games' => '/player/player%20%26%20one/random',
            ],
            array_combine($matches[3], $matches[2])
        );
        $this->assertSame(
            ['btn btn-outline-primary d-flex align-items-center justify-content-center'],
            array_values(array_unique($matches[1]))
        );
    }

    public function testMarksTheCurrentPage(): void
    {
        $html = new PlayerNavigationRenderer()->render(PlayerPage::Log, 'Ragowit');

        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertStringContainsString(
            '<a class="btn btn-primary active d-flex align-items-center justify-content-center"'
                . ' href="/player/Ragowit/log" aria-current="page">Log</a>',
            $html
        );
    }
}
