<?php

declare(strict_types=1);

use PSN100\Game\GameTrophyRow;

require_once __DIR__ . '/../wwwroot/classes/Utility.php';
require_once __DIR__ . '/../wwwroot/classes/TrophyType.php';
require_once __DIR__ . '/../wwwroot/classes/TrophyMetaStatus.php';
require_once __DIR__ . '/../wwwroot/classes/Html.php';

final class GameTrophyRowTest extends TestCase
{
    private function createRow(array $data, bool $usesPlayStation5Assets = false): GameTrophyRow
    {
        $defaults = [
            'id' => 1,
            'order_id' => 1,
            'type' => 'bronze',
            'name' => 'Example Trophy',
            'detail' => 'Complete the tutorial.',
            'icon_url' => 'icon.png',
            'rarity_percent' => 12.5,
            'in_game_rarity_percent' => 0.0,
            'status' => 0,
        ];

        return GameTrophyRow::fromArray($data + $defaults, new Utility(), $usesPlayStation5Assets);
    }

    public function testGetIconPathUsesPlatformSpecificPlaceholder(): void
    {
        $ps5Row = $this->createRow(['icon_url' => '.png'], true);
        $ps4Row = $this->createRow(['icon_url' => '.png'], false);

        $this->assertSame('../missing-ps5-game-and-trophy.png', $ps5Row->getIconPath());
        $this->assertSame('../missing-ps4-trophy.png', $ps4Row->getIconPath());
    }

    public function testRowAttributesIncludeWarningForUnobtainableTrophy(): void
    {
        $row = $this->createRow(['status' => 1]);

        $attributes = $row->getRowAttributes(null);

        $this->assertStringContainsString('class="table-warning"', $attributes);
        $this->assertStringContainsString('title="', $attributes);
    }

    public function testRowAttributesIncludeSuccessForEarnedTrophy(): void
    {
        $row = $this->createRow(['earned' => 1]);

        $attributes = $row->getRowAttributes('18446744073709551615');

        $this->assertSame(' class="table-success"', $attributes);
    }

    public function testTimestampHelpersDetectMissingTimestamp(): void
    {
        $row = $this->createRow(['earned' => 1, 'earned_date' => 'No Timestamp']);

        $this->assertFalse($row->hasRecordedEarnedDate());
        $this->assertTrue($row->shouldDisplayNoTimestampMessage());
    }

    public function testProgressDisplayUsesZeroWhenProgressMissing(): void
    {
        $row = $this->createRow(['progress_target_value' => 25]);

        $this->assertSame('0/25', $row->getProgressDisplay());
    }

    public function testProgressDisplayUsesTargetWhenEarnedWithoutProgress(): void
    {
        $row = $this->createRow(['progress_target_value' => 15, 'earned' => 1]);

        $this->assertSame('15/15', $row->getProgressDisplay());
    }

    public function testProgressDisplayUsesTargetWhenEarnedWithPartialProgress(): void
    {
        $row = $this->createRow([
            'progress_target_value' => 10,
            'progress' => 9,
            'earned' => 1,
        ]);

        $this->assertSame('10/10', $row->getProgressDisplay());
    }

    public function testInGameRarityPercentUsesStoredValue(): void
    {
        $row = $this->createRow([
            'in_game_rarity_percent' => 12.5,
        ]);

        $this->assertSame(12.5, $row->getInGameRarityPercent());
    }

    public function testInGameRarityPercentReturnsZeroWhenMissing(): void
    {
        $row = $this->createRow([
            'in_game_rarity_percent' => 0.0,
        ]);

        $this->assertSame(0.0, $row->getInGameRarityPercent());
    }

    public function testGetTypeReturnsTrophyTypeEnum(): void
    {
        $row = $this->createRow(['type' => 'platinum']);

        $this->assertSame(TrophyType::Platinum, $row->getType());
        $this->assertSame(TrophyType::Platinum, $row->getTrophyType());
        $this->assertSame('/img/trophy-platinum.svg', $row->getTypeIconPath());
        $this->assertSame('#667fb2', $row->getTypeColor());
    }

    public function testGetTrophyLinkEncodesPlayerOnlineId(): void
    {
        $row = $this->createRow(['id' => 42, 'name' => 'Example Trophy']);

        $this->assertSame('/trophy/42-example-trophy', $row->getTrophyLink());
        $this->assertSame('/trophy/42-example-trophy/Player_Name', $row->getTrophyLink('Player_Name'));
        $this->assertSame('/trophy/42-example-trophy/Player%2FName', $row->getTrophyLink('Player/Name'));
    }
}
