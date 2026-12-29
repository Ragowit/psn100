<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\GameHistoryRenderer;
use PSN100\Image\PsnImageType;

final class GameHistoryRendererTest extends TestCase
{
    public function testRenderTextDiffHighlightsChanges(): void
    {
        $renderer = new GameHistoryRenderer();
        $diff = [
            'previous' => 'Old name',
            'current' => 'New name',
        ];

        $html = $renderer->renderTextDiff($diff);

        $this->assertStringContainsString('history-diff', $html);
        $this->assertStringContainsString('history-highlight--removed', $html);
        $this->assertStringContainsString('history-highlight--added', $html);
        $this->assertStringContainsString('Old', $html);
        $this->assertStringContainsString('New', $html);
    }

    public function testRenderNumberDiffWrapsValuesInBlocks(): void
    {
        $renderer = new GameHistoryRenderer();
        $diff = [
            'previous' => 5,
            'current' => 10,
        ];

        $html = $renderer->renderNumberDiff($diff);

        $this->assertStringContainsString('history-diff__previous', $html);
        $this->assertStringContainsString('history-diff__current', $html);
        $this->assertStringContainsString('5', $html);
        $this->assertStringContainsString('10', $html);
    }

    public function testRenderIconDiffUsesMissingAssetFallback(): void
    {
        $renderer = new GameHistoryRenderer();
        $game = $this->createGameDetails();

        $html = $renderer->renderIconDiff([
            'previous' => '.png',
            'current' => '.png',
        ], $game, PsnImageType::Title, 'Sample');

        $this->assertStringContainsString('missing-ps5-game-and-trophy.png', $html);
    }

    public function testRenderSingleIconOutputsPlaceholderForNull(): void
    {
        $renderer = new GameHistoryRenderer();
        $game = $this->createGameDetails();

        $html = $renderer->renderSingleIcon(null, $game, PsnImageType::Trophy, 'Reward');

        $this->assertStringContainsString('history-diff__empty', $html);
    }

    private function createGameDetails(): GameDetails
    {
        return new GameDetails(1, 'Sample Game', 'NPWR00001_00', platform: 'PS5');
    }
}
