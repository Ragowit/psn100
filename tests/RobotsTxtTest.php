<?php

declare(strict_types=1);

use PSN100\PlayerRouteView;

require_once __DIR__ . '/TestCase.php';

final class RobotsTxtTest extends TestCase
{
    public function testOnlyTheExpensivePlayerSubpagesAreDisallowed(): void
    {
        $robots = (string) file_get_contents(__DIR__ . '/../wwwroot/robots.txt');
        preg_match_all('/^Disallow: (.*)$/m', $robots, $matches);

        $expected = array_map(
            static fn(PlayerRouteView $view): string => '/player/*/' . $view->value,
            [PlayerRouteView::Advisor, PlayerRouteView::Log, PlayerRouteView::Random, PlayerRouteView::Report]
        );

        $this->assertSame($expected, $matches[1]);
        $this->assertSame(1, preg_match_all('/^User-agent: \*$/m', $robots));
    }
}
