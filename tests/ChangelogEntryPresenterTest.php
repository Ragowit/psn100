<?php

declare(strict_types=1);

use PSN100\ChangelogEntry;
use PSN100\ChangelogEntryPresenter;

require_once __DIR__ . '/TestCase.php';

final class ChangelogEntryPresenterTest extends TestCase
{
    public function testGetMessageEscapesUnsafeExtraText(): void
    {
        $entry = ChangelogEntry::fromArray([
            'time' => '2026-01-01 12:00:00',
            'change_type' => 'GAME_DELETE',
            'extra' => '<script>alert(1)</script>',
        ]);

        $presenter = new ChangelogEntryPresenter($entry);
        $message = $presenter->getMessage();

        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $message);
        $this->assertFalse(str_contains($message, '<script>'));
    }

    public function testTellsWhatHasBeenReset(): void
    {
        $version = [
            'change_type' => 'GAME_RESET',
            'param_1' => 5,
            'param_1_name' => 'Racer',
            'param_1_platform' => 'PS4',
            'param_1_region' => 'JP',
        ];
        $mergedGame = ['param_2' => 7, 'param_2_name' => 'Racer World', 'param_2_platform' => 'PS4,PS5'];

        $this->assertSame('Merged trophies have been reset for Racer (PS4).', $this->describe($version));
        $this->assertSame(
            'Racer JP (PS4) is no longer merged into Racer World (PS4 PS5)',
            $this->describe([...$version, ...$mergedGame])
        );
    }

    public function testDoesNotLinkToAGameThatHasBeenDeleted(): void
    {
        $entry = [
            'change_type' => 'GAME_MERGE',
            'param_1' => 5,
            'param_1_name' => 'Racer',
            'param_1_platform' => 'PS4',
            'param_2' => 7,
        ];

        $this->assertSame('Racer (PS4) was merged into a game that has been deleted', $this->describe($entry));
        $this->assertFalse(str_contains(new ChangelogEntryPresenter(ChangelogEntry::fromArray($entry))->getMessage(), '/game/7'));
    }

    /**
     * @param array<string, int|string> $row
     */
    private function describe(array $row): string
    {
        return strip_tags(new ChangelogEntryPresenter(ChangelogEntry::fromArray($row))->getMessage());
    }
}
