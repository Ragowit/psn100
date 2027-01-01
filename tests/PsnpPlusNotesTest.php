<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;
use PSN100\PsnpPlus\PsnpPlusNote;
use PSN100\PsnpPlus\PsnpPlusNotes;

require_once __DIR__ . '/MysqlTestCase.php';

final class PsnpPlusNotesTest extends MysqlTestCase
{
    private const string MERGED = 'MERGE_000001';

    public function testAGameHasTheNoteWithItsPsnprofilesId(): void
    {
        $this->addGame(1, 'NPWR00001_00', 101);
        $this->addGame(2, 'NPWR00002_00', 102);
        $this->addGame(3, 'NPWR00003_00', null);
        $this->saveNotes([101 => 'The servers are closed.', 102 => null, 103 => 'Another game.']);

        $this->assertSame([['The servers are closed.', []]], $this->find(1, 'NPWR00001_00'));
        $this->assertSame([], $this->find(2, 'NPWR00002_00'));
        $this->assertSame([], $this->find(3, 'NPWR00003_00'));
    }

    public function testAVersionWithoutANoteHasThatOfTheMergedGame(): void
    {
        $this->addGame(1, self::MERGED, 105);
        $this->addGame(2, 'NPWR00002_00', 102, self::MERGED);
        $this->addGame(3, 'NPWR00003_00', 103, self::MERGED);
        $this->addGame(4, 'NPWR00004_00', null, self::MERGED);
        $this->saveNotes([102 => 'Version.', 103 => null, 105 => 'Merged game.']);

        $this->assertSame([['Version.', []]], $this->find(2, 'NPWR00002_00', self::MERGED));
        $this->assertSame([['Merged game.', []]], $this->find(3, 'NPWR00003_00', self::MERGED));
        $this->assertSame([['Merged game.', []]], $this->find(4, 'NPWR00004_00', self::MERGED));
    }

    public function testAMergedGameHasEveryNoteOfItsVersions(): void
    {
        $versions = [
            $this->addGame(5, 'NPWR00005_00', 105, self::MERGED),
            $this->addGame(2, 'NPWR00002_00', 102, self::MERGED),
            $this->addGame(3, 'NPWR00003_00', 103, self::MERGED),
            $this->addGame(4, 'NPWR00004_00', null, self::MERGED),
        ];
        $this->addGame(1, self::MERGED, null);
        $expected = [
            'Only one version has a note.' => [[102 => 'A'], [['A', [2]]]],
            'The versions have different notes.' => [
                [102 => 'A', 103 => 'B', 105 => 'A'],
                [['A', [5, 2]], ['B', [3]]],
            ],
            'One version lacks the note of the others.' => [[102 => '7', 103 => '7', 105 => '7'], [['7', [5, 2, 3]]]],
            'None has a note.' => [[102 => null, 200 => 'Another game.'], []],
        ];

        foreach ($expected as $case => [$notes, $found]) {
            $this->saveNotes($notes);
            $this->assertSame($found, $this->find(1, self::MERGED, null, $versions), $case);
        }

        $this->saveNotes([102 => 'A', 103 => 'A', 105 => 'A']);
        $this->assertSame(
            [['A', []]],
            $this->find(1, self::MERGED, null, array_slice($versions, 0, 3)),
            'A note that is about all versions is about the game.'
        );
    }

    public function testTheNoteOfAMergedGameIsNotRepeatedForItsVersions(): void
    {
        $this->addGame(1, self::MERGED, 102);
        $versions = [
            $this->addGame(2, 'NPWR00002_00', 102, self::MERGED),
            $this->addGame(3, 'NPWR00003_00', 103, self::MERGED),
        ];
        $this->saveNotes([102 => 'A', 103 => 'B']);

        $this->assertSame([['A', []], ['B', [3]]], $this->find(1, self::MERGED, null, $versions));
    }

    public function testRendersTheLinksInANote(): void
    {
        $link = '<a href="%s" target="_blank" rel="noopener">%s</a>';
        $notes = [
            'Closed. [More info](https://example.com/fix).'
                => 'Closed. ' . sprintf($link, 'https://example.com/fix', 'More info') . '.',
            '[A & B](http://example.com/?a=1&b="2") and [C]( https://example.com/c )'
                => sprintf($link, 'http://example.com/?a=1&amp;b=&quot;2&quot;', 'A &amp; B')
                    . ' and ' . sprintf($link, 'https://example.com/c', 'C'),
            '<b>Bold</b> [click](javascript:alert(1)) [here](//example.com) [1]'
                => '&lt;b&gt;Bold&lt;/b&gt; [click](javascript:alert(1)) [here](//example.com) [1]',
        ];

        foreach ($notes as $text => $html) {
            $this->assertSame($html, new PsnpPlusNote($text)->render());
        }
    }

    private function addGame(int $id, string $npCommunicationId, ?int $psnprofilesId, ?string $merged = null): Game
    {
        $this->fixture->addGame(
            $npCommunicationId,
            ['id' => $id],
            ['psnprofiles_id' => $psnprofilesId, 'parent_np_communication_id' => $merged]
        );

        return new Game($id, $npCommunicationId);
    }

    /**
     * @param non-empty-array<int, ?string> $notes by PSNProfiles id
     */
    private function saveNotes(array $notes): void
    {
        new PsnpPlusList($this->database)->replace(array_map(
            static fn (int $psnprofilesId, ?string $note): PsnpPlusGame => new PsnpPlusGame($psnprofilesId, [0], $note),
            array_keys($notes),
            $notes
        ));
    }

    /**
     * @param list<Game> $versions
     * @return list<array{string, list<int>}> each note with the ids of the versions that it's about
     */
    private function find(int $id, string $npCommunicationId, ?string $merged = null, array $versions = []): array
    {
        $game = new GameDetails($id, 'Game', $npCommunicationId, parentNpCommunicationId: $merged);

        return array_map(
            static fn (PsnpPlusNote $note): array => [$note->render(), array_column($note->versions, 'id')],
            new PsnpPlusNotes($this->database)->find($game, $versions)
        );
    }
}
