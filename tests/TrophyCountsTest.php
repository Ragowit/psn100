<?php

declare(strict_types=1);

use PSN100\TrophyCounts;
use PSN100\TrophyProgress;

require_once __DIR__ . '/TestCase.php';

final class TrophyCountsTest extends TestCase
{
    public function testTheBestTrophiesComeFirst(): void
    {
        $this->assertSame(
            'Platinum 1 • Gold 2 • Silver 3 • Bronze 4',
            $this->getText(new TrophyCounts(4, 3, 2, 1)->render())
        );
        $this->assertStringContainsString(
            '<img src="/img/trophy-gold.svg" alt="Gold" height="18"> <span class="trophy-gold">2</span>',
            new TrophyCounts(4, 3, 2, 1)->render()
        );
    }

    public function testTheTrophiesOfAPlayerAreShownOutOfAllThereAre(): void
    {
        $earned = new TrophyCounts(1, 2, 3, 0);
        $total = new TrophyCounts(10, 20, 30, 1);

        $this->assertSame(
            'Platinum 0/1 • Gold 3/30 • Silver 2/20 • Bronze 1/10',
            $this->getText($earned->render($total))
        );
        $this->assertSame(
            'Gold 3/30 • Silver 2/20 • Bronze 1/10',
            $this->getText($earned->render($total, withPlatinum: false))
        );
    }

    public function testTheBarIsAsWideAsTheProgress(): void
    {
        $progress = TrophyProgress::fromRow(['bronze' => '3', 'progress' => '42']);

        $this->assertSame([3, 42], [$progress->trophies->bronze, $progress->percent]);
        $this->assertStringContainsString('aria-valuenow="42"', $progress->renderBar());
        $this->assertStringContainsString(
            '<div class="progress-bar" style="width: 42%">42%</div>',
            $progress->renderBar()
        );
        $this->assertStringContainsString('<div class="progress-bar bg-success"', $progress->renderBar('bg-success'));
        $this->assertFalse($progress->isCompleted());
        $this->assertTrue(new TrophyProgress(new TrophyCounts(), 100)->isCompleted());
    }

    /**
     * What a visitor reads, with the name of each icon.
     */
    private function getText(string $html): string
    {
        return html_entity_decode(strip_tags((string) preg_replace('/<img [^>]*alt="([^"]*)"[^>]*>/', '$1', $html)));
    }
}
