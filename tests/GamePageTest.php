<?php

declare(strict_types=1);

use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * What the alerts at the top of a game's page say.
 */
final class GamePageTest extends MysqlTestCase
{
    public function testAMergedGameTellsWhichVersionsEachNoteOfPsnpPlusIsAbout(): void
    {
        $this->fixture->addGame('MERGE_000001', ['id' => 1, 'name' => 'Zenith']);
        foreach ([2 => ['PS4', null], 3 => ['PS4', 'EU'], 4 => ['PS5', null]] as $id => [$platform, $region]) {
            $this->fixture->addGame(
                "NPWR0000{$id}_00",
                ['id' => $id, 'name' => "Zenith {$id}", 'platform' => $platform],
                ['psnprofiles_id' => $id, 'region' => $region, 'parent_np_communication_id' => 'MERGE_000001']
            );
        }
        $list = new PsnpPlusList($this->database);
        $list->replace([
            new PsnpPlusGame(2, [0], 'Closed in <May>.'),
            new PsnpPlusGame(3, [0], 'Closed in <May>.'),
            new PsnpPlusGame(4, [0], 'Closed in [June](https://example.com/).'),
        ]);

        $html = PageProcess::visit('/game/1-zenith');

        $this->assertStringContainsString(
            '<strong>PSNP+ note for <a href="/game/2-zenith-2">PS4</a> and <a href="/game/3-zenith-3">PS4 (EU)</a>:'
                . '</strong> Closed in &lt;May&gt;.</div>',
            $html
        );
        $this->assertStringContainsString(
            '<strong>PSNP+ note for <a href="/game/4-zenith-4">PS5</a>:</strong> Closed in'
                . ' <a href="https://example.com/" target="_blank" rel="noopener">June</a>.</div>',
            $html
        );
        $this->assertStringContainsString(
            '<strong>PSNP+ note:</strong> Closed in &lt;May&gt;.</div>',
            PageProcess::visit('/game/3-zenith-3')
        );
    }

    public function testAReplacedGameLinksToTheGamesToPlayInstead(): void
    {
        foreach (range(1, 3) as $id) {
            $this->fixture->addGame("NPWR0000{$id}_00", ['id' => $id, 'name' => "Game {$id}"]);
        }
        $links = array_map(
            static fn (int $id): string => sprintf('<a href="/game/%d-game-%1$d">Game %1$d</a>', $id),
            range(1, 3)
        );
        $expected = [
            '1' => $links[0],
            '1,2' => "{$links[0]} and {$links[1]}",
            '1,2,3' => "{$links[0]}, {$links[1]}, and {$links[2]}",
        ];
        $this->fixture->addGame('NPWR00004_00', ['id' => 4, 'name' => 'Old Game'], ['status' => 3]);

        foreach ($expected as $ids => $text) {
            $this->fixture->execute(
                "UPDATE trophy_title_meta SET obsolete_ids = ? WHERE np_communication_id = 'NPWR00004_00'",
                [(string) $ids]
            );

            $this->assertStringContainsString(" Please play {$text} instead.</div>", PageProcess::visit('/game/4'));
        }
    }
}
