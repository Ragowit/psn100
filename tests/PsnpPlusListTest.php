<?php

declare(strict_types=1);

use PSN100\PsnpPlus\PsnpPlusDifference;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;

require_once __DIR__ . '/MysqlTestCase.php';

final class PsnpPlusListTest extends MysqlTestCase
{
    private PsnpPlusList $list;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->list = new PsnpPlusList($this->database);
    }

    public function testNothingIsComparedBeforeTheFirstDownload(): void
    {
        $this->addGame(1, 'Game', 101, [1]);
        $this->list->hideMissingGame(900);

        $this->assertSame(null, $this->list->compare());
    }

    public function testADownloadReplacesTheList(): void
    {
        $this->list->replace([new PsnpPlusGame(5, [1]), new PsnpPlusGame(7, [3, 4], 'Old note')]);
        $this->fixture->execute("UPDATE psnp_plus_game SET saved_at = '2026-12-24 15:00:00'");
        $this->assertSame('2026-12-24T15:00:00+00:00', $this->list->compare()?->downloadedAt->format(DATE_ATOM));

        $this->list->replace([new PsnpPlusGame(7, [0], "Servern är \"stängd\" 🎮"), new PsnpPlusGame(8, [])]);

        $this->assertSame(
            [
                ['psnprofiles_id' => 7, 'trophies' => '[0]', 'note' => "Servern är \"stängd\" 🎮"],
                ['psnprofiles_id' => 8, 'trophies' => '[]', 'note' => null],
            ],
            $this->fixture->execute('SELECT psnprofiles_id, trophies, note FROM psnp_plus_game')->fetchAll()
        );
        $this->assertTrue($this->list->compare()->downloadedAt > new DateTimeImmutable('2026-12-25'));
    }

    public function testAListThatCannotBeSavedLeavesTheOldOne(): void
    {
        $this->list->replace([new PsnpPlusGame(5, [1])]);

        try {
            $this->list->replace([new PsnpPlusGame(6, [1]), new PsnpPlusGame(-7, [1])]);
            $this->fail('A game without a valid id was saved.');
        } catch (PDOException) {
            $this->assertSame([5], $this->list->compare()?->missingGames);
        }
    }

    public function testFindsTheTrophiesThatAreNotTheSame(): void
    {
        $this->addGame(1, 'The same', 101, [1, 3]);
        $this->addGame(2, 'Some of each', 102, [4]);
        $this->addGame(3, 'All of them', 103, [1, 2]);
        $this->addGame(4, 'Already all of them', 104, [1, 2, 3, 4]);
        $this->addGame(5, 'A note only', 105, [2]);
        $this->list->replace([
            new PsnpPlusGame(101, [1, 3]),
            new PsnpPlusGame(102, [1, 3]),
            new PsnpPlusGame(103, [0]),
            new PsnpPlusGame(104, [0]),
            new PsnpPlusGame(105, [], 'A note'),
        ]);
        $report = $this->list->compare();

        $this->assertSame(
            [
                [5, 'A note only', 105, [], [2 => 52], []],
                [3, 'All of them', 103, [3 => 33, 4 => 34], [], []],
                [2, 'Some of each', 102, [1 => 21, 3 => 23], [4 => 24], []],
            ],
            self::describe($report->differences ?? [])
        );
        $this->assertSame([[], []], [$report?->missingGames, $report?->unlistedGames]);
        $this->assertSame(3, $report?->countGames());
    }

    public function testTellsWhichTrophiesOnTheListTheGameDoesNotHave(): void
    {
        $this->addGame(1, 'Game with new trophies', 101, [1, 4]);
        $this->list->replace([new PsnpPlusGame(101, [1, 2, 4, 5, 6])]);

        $this->assertSame(
            [[1, 'Game with new trophies', 101, [2 => 12], [], [5, 6]]],
            self::describe($this->list->compare()->differences ?? [])
        );
    }

    public function testComparesEveryGameWithThePsnprofilesId(): void
    {
        $this->addGame(1, 'Version', 101, [1]);
        $this->addGame(2, 'Version', 101, []);
        $this->addGame(3, 'Version', 101, [1, 2], 'MERGE_000003');
        $this->list->replace([new PsnpPlusGame(101, [1])]);

        $this->assertSame(
            [[2, 'Version', 101, [1 => 21], [], []], [3, 'Version', 101, [], [2 => 32], []]],
            self::describe($this->list->compare()->differences ?? [])
        );
    }

    public function testFindsTheGamesThatAreNoLongerOnTheList(): void
    {
        $this->addGame(1, 'Fixed', 101, [2, 3]);
        $this->addGame(2, 'Without an id', null, [1]);
        $this->addGame(3, 'Merged', null, [1], 'MERGE_000003');
        $this->addGame(4, 'Everything obtainable', 104, []);
        $this->list->replace([new PsnpPlusGame(900, [1])]);
        $report = $this->list->compare();

        $this->assertSame(
            [[1, 'Fixed', 101, [], [2 => 12, 3 => 13], []], [2, 'Without an id', null, [], [1 => 21], []]],
            self::describe($report->unlistedGames ?? [])
        );
        $this->assertSame([], $report?->differences);
        $this->assertSame(3, $report?->countGames(), 'The missing game counts too.');
    }

    public function testAHiddenGameIsOnlyHiddenAsLongAsItIsMissing(): void
    {
        $this->addGame(1, 'Released after all', 101, []);
        $this->list->replace([
            new PsnpPlusGame(101, [1]),
            new PsnpPlusGame(902, [1]),
            new PsnpPlusGame(901, [1]),
            new PsnpPlusGame(903, [1]),
        ]);
        $findMissing = fn (): array => [
            $this->list->compare()?->missingGames,
            $this->list->compare()?->hiddenGames,
            $this->list->compare()?->countGames(),
        ];
        $this->assertSame([[901, 902, 903], [], 4], $findMissing());

        foreach ([902, 901, 902, 101, 777] as $psnprofilesId) {
            $this->list->hideMissingGame($psnprofilesId);
        }

        $this->assertSame([[903], [901, 902], 2], $findMissing());
        $this->assertSame(
            [[1, 'Released after all', 101, [1 => 11], [], []]],
            self::describe($this->list->compare()->differences ?? [])
        );

        $this->list->showMissingGame(901);
        $this->list->replace([new PsnpPlusGame(901, [1]), new PsnpPlusGame(902, [1])]);

        $this->assertSame([[901], [902], 1], $findMissing(), 'The games stay hidden when the list is replaced.');
    }

    /**
     * Adds a game with four trophies. The ids of them are that of the game and their number.
     *
     * @param list<int> $unobtainable the numbers of its unobtainable trophies
     */
    private function addGame(
        int $id,
        string $name,
        ?int $psnprofilesId,
        array $unobtainable,
        ?string $npCommunicationId = null,
    ): void {
        $npCommunicationId ??= sprintf('NPWR%05d_00', $id);
        $this->fixture->addGame($npCommunicationId, ['id' => $id, 'name' => $name], ['psnprofiles_id' => $psnprofilesId]);

        foreach (range(1, 4) as $number) {
            $this->fixture->addTrophy(
                $npCommunicationId,
                'default',
                $number - 1,
                'bronze',
                ['id' => (int) "{$id}{$number}"],
                ['status' => (int) in_array($number, $unobtainable, true)]
            );
        }
    }

    /**
     * @param list<PsnpPlusDifference> $differences
     * @return list<list<mixed>>
     */
    private static function describe(array $differences): array
    {
        return array_map(
            static fn (PsnpPlusDifference $game): array => array_values(get_object_vars($game)),
            $differences
        );
    }
}
