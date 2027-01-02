<?php

declare(strict_types=1);

use PSN100\Changelog\ChangelogEntry;
use PSN100\Changelog\ChangelogGame;
use PSN100\ChangelogEntryType;

require_once __DIR__ . '/TestCase.php';

final class ChangelogEntryTest extends TestCase
{
    public function testTellsWhatHasBeenDoneWithTheGame(): void
    {
        $version = new ChangelogGame(5, 'Racer', 'PS3, PS4', 'JP');
        $mergedGame = new ChangelogGame(7, 'Racer World', 'PS5');
        $texts = [
            'GAME_CLONE' => 'Racer (PS3 PS4) was cloned: Racer World (PS5)',
            'GAME_COPY' => 'Copied trophy data from Racer JP (PS3 PS4) into Racer World (PS5).',
            'GAME_DELETE' => "The merged game entry for 'Old Racer' has been deleted.",
            'GAME_DELISTED' => 'Racer (PS3 PS4) status was set to delisted.',
            'GAME_DELISTED_AND_OBSOLETE' => 'Racer (PS3 PS4) status was set to delisted &amp; obsolete.',
            'GAME_HISTORY_SNAPSHOT' => 'A new trophy history snapshot was recorded for Racer JP (PS3 PS4).',
            'GAME_MERGE' => 'Racer JP (PS3 PS4) was merged into Racer World (PS5)',
            'GAME_NORMAL' => 'Racer (PS3 PS4) status was set to normal.',
            'GAME_OBSOLETE' => 'Racer (PS3 PS4) status was set to obsolete.',
            'GAME_OBTAINABLE' => 'Trophies have been tagged as obtainable for Racer JP (PS3 PS4).',
            'GAME_RESCAN' => 'Racer JP (PS3 PS4) was rescanned.',
            'GAME_RESET' => 'Racer JP (PS3 PS4) is no longer merged into Racer World (PS5)',
            'GAME_UNOBTAINABLE' => 'Trophies have been tagged as unobtainable for Racer JP (PS3 PS4).',
            'GAME_UPDATE' => 'Racer JP (PS3 PS4) was updated.',
            'GAME_VERSION' => 'Racer JP (PS3 PS4) has a new version.',
        ];

        foreach (ChangelogEntryType::cases() as $type) {
            $entry = new ChangelogEntry(new DateTimeImmutable(), $type, $version, $mergedGame, 'Old Racer');

            $this->assertSame($texts[$type->value] ?? null, strip_tags($entry->render()), $type->value);
        }
    }

    public function testAMergedGameCanBeResetAsAWhole(): void
    {
        $this->assertSame(
            'Merged trophies have been reset for <a href="/game/7-racer-world">Racer World</a>.',
            $this->render(ChangelogEntryType::GAME_RESET, new ChangelogGame(7, 'Racer World'))
        );
    }

    public function testDoesNotLinkToAGameThatHasBeenDeleted(): void
    {
        $this->assertSame(
            '<a href="/game/5-racer">Racer</a> (<span class="badge rounded-pill text-bg-primary">PS4</span>)'
                . ' was merged into a game that has been deleted',
            $this->render(
                ChangelogEntryType::GAME_MERGE,
                new ChangelogGame(5, 'Racer', 'PS4'),
                new ChangelogGame(7, null)
            )
        );
    }

    public function testEscapesTheNames(): void
    {
        $this->assertSame(
            "The merged game entry for 'Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;' has been deleted.",
            $this->render(ChangelogEntryType::GAME_DELETE, new ChangelogGame(5, null), null, 'Tom & <b>Jerry</b>')
        );
        $this->assertSame(
            '<a href="/game/5-tom-and-b-jerry-b">Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;</a> '
                . '<span class="badge rounded-pill text-bg-primary">&lt;i&gt;</span> was updated.',
            $this->render(ChangelogEntryType::GAME_UPDATE, new ChangelogGame(5, 'Tom & <b>Jerry</b>', '', '<i>'))
        );
    }

    private function render(
        ChangelogEntryType $type,
        ChangelogGame $game,
        ?ChangelogGame $otherGame = null,
        string $extra = '',
    ): string {
        return new ChangelogEntry(new DateTimeImmutable(), $type, $game, $otherGame, $extra)->render();
    }
}
