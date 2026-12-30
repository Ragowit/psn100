<?php

declare(strict_types=1);

use PSN100\Merge\AutomaticMerger;

require_once __DIR__ . '/MergeTestCase.php';

final class AutomaticMergerTest extends MergeTestCase
{
    private AutomaticMerger $merger;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->merger = new AutomaticMerger($this->database);
    }

    public function testANewVersionIsMergedIntoTheMergedGame(): void
    {
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second']]);
        $ps4 = $this->addGame(self::PS4, ['default' => [
            'Platinum',
            ['name' => " First\t", 'detail' => 'About First'],
            ['name' => 'Second', 'detail' => 'ABOUT SECOND '],
        ]]);

        $this->merger->mergeNewTitle(self::PS4);

        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS4));
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $this->connections(self::PS4));
        $this->assertSame([['GAME_MERGE', $ps4, $merged]], $this->changelog());

        $this->merger->mergeNewTitle(self::PS4);

        $this->assertCount(1, $this->changelog());
    }

    public function testTheMergedGameGetsTheLookOfItsFirstPlayStation5Version(): void
    {
        $merged = $this->addGame(
            self::MERGED,
            ['default' => ['Platinum', 'First']],
            ['icon_url' => 'old.png', 'platform' => 'PS4']
        );
        $ps5 = $this->addGame(
            self::PS5,
            ['default' => ['Platinum', ['name' => 'First', 'icon_url' => 'better.png']]],
            ['icon_url' => 'new.png', 'platform' => 'PS5']
        );

        $this->merger->mergeNewTitle(self::PS5);

        $this->assertSame(
            ['new.png', 'PS4,PS5'],
            $this->fixture->execute('SELECT icon_url, platform FROM trophy_title WHERE id = ?', [$merged])
                ->fetch(PDO::FETCH_NUM)
        );
        $this->assertSame(
            'better.png',
            $this->fixture->fetchValue(
                'SELECT icon_url FROM trophy WHERE np_communication_id = ? AND order_id = 1',
                [self::MERGED]
            )
        );
        $this->assertSame(
            [['GAME_MERGE', $ps5, $merged], ['GAME_COPY', $ps5, $merged], ['GAME_HISTORY_SNAPSHOT', $merged, null]],
            $this->changelog()
        );
    }

    public function testVersionsWithoutAMergedGameGetOne(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', 'First', 'Second']], ['platform' => 'PS4']);
        $ps5 = $this->addGame(
            self::PS5,
            ['default' => ['Platinum', 'Second', 'First']],
            ['icon_url' => 'new.png', 'platform' => 'PS5']
        );
        $this->play(self::PS4, '7', [1 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');

        $this->merger->mergeNewTitle(self::PS4);

        $merged = (int) $this->fixture->fetchValue('SELECT MAX(id) FROM trophy_title');
        $np = sprintf('MERGE_%06d', $merged);
        $this->assertSame(
            'new.png',
            $this->fixture->fetchValue('SELECT icon_url FROM trophy_title WHERE id = ?', [$merged])
        );
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $this->connections(self::PS5));
        $this->assertSame([0 => 0, 1 => 2, 2 => 1], $this->connections(self::PS4));
        $this->assertSame([[2, $np], [2, $np]], [$this->mergeStatus(self::PS4), $this->mergeStatus(self::PS5)]);
        $this->assertSame(
            [1, 0, 0, 0, 50, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer($np, '7')
        );
        $this->assertSame(
            [['GAME_CLONE', $ps5, $merged], ['GAME_MERGE', $ps4, $merged], ['GAME_MERGE', $ps5, $merged]],
            $this->changelog()
        );
    }

    public function testAPersonHasToTellTrophiesWithTheSameTextsApart(): void
    {
        $trophies = ['Hidden', 'Hidden', 'Other'];
        $this->addGame(self::PS4, ['default' => $trophies], ['platform' => 'PS4']);
        $this->addGame(self::PS5, ['default' => array_reverse($trophies)], ['platform' => 'PS5']);

        $this->merger->mergeNewTitle(self::PS5);

        $this->assertSame([], $this->changelog());
        $this->assertSame(
            [
                'Racer (NPWR00004_00) was not merged automatically with NPWR00005_00. They have the same trophies in '
                    . 'different orders, and some of the trophies have the same name and text.',
            ],
            $this->logMessages()
        );

        // Two versions in the same order are merged anyway.
        $this->addGame('NPWR00006_00', ['default' => array_reverse($trophies)], ['platform' => 'PS4']);
        $this->merger->mergeNewTitle('NPWR00006_00');

        $this->assertSame(['GAME_CLONE', 'GAME_MERGE', 'GAME_MERGE'], array_column($this->changelog(), 0));
        $this->assertSame([0, 2, 2], array_map(
            fn (string $npCommunicationId): int => $this->mergeStatus($npCommunicationId)[0],
            [self::PS4, self::PS5, 'NPWR00006_00']
        ));
    }

    public function testDifferentGamesAreLeftAlone(): void
    {
        $this->addGame(self::PS5, ['default' => ['Platinum', 'First']]);
        $this->addGame(self::PS4, ['default' => ['Platinum', 'Second']]);
        $this->addGame('NPWR00006_00', ['default' => ['Platinum', 'First', 'Second']]);
        $this->addGame('NPWR00007_00', ['default' => ['Platinum', 'First']], ['name' => 'Racer 2']);
        $this->addGame('NPWR00008_00', []);
        $this->addGame('NPWR00009_00', ['default' => ['Platinum', 'First']]);
        $this->change(
            'trophy_title_meta',
            ['status' => 2, 'parent_np_communication_id' => self::OTHER_MERGED],
            ['np_communication_id' => 'NPWR00009_00']
        );

        foreach ([self::PS5, 'NPWR00008_00', 'NPWR00009_00', 'NPWR00010_00'] as $npCommunicationId) {
            $this->merger->mergeNewTitle($npCommunicationId);
        }

        $this->assertSame([], $this->changelog());
        $this->assertSame([], $this->logMessages());
    }

    public function testTheMergeWaitsForSomebodyWhoIsInTheWay(): void
    {
        $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']]);
        $this->addGame(self::PS4, ['default' => ['Platinum', 'First']]);
        $scan = static fn (PDO $other) => $other->exec('UPDATE trophy_title_meta SET owners = 5');
        $merger = new AutomaticMerger($this->database, $this->standInTheWay($scan));

        $merger->mergeNewTitle(self::PS4);

        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS4));
        $this->assertSame(1, $this->fixture->fetchValue('SELECT IS_FREE_LOCK(?)', ['psn100_automatic_merge']));
    }

    /**
     * @return list<string>
     */
    private function logMessages(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }
}
