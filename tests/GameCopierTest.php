<?php

declare(strict_types=1);

use PSN100\Merge\GameCopier;
use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;

require_once __DIR__ . '/MergeTestCase.php';

final class GameCopierTest extends MergeTestCase
{
    private GameCopier $copier;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->copier = new GameCopier($this->database);
    }

    public function testTheMergedGameGetsTheNewTrophiesAndThePlayersWhoHaveThem(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => ['Platinum', 'First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']]);
        $this->play(self::PS5, '7', [0 => '2024-01-01 00:00:00', 1 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $this->play(self::PS5, '8', [1 => '2024-02-02 00:00:00'], '2024-02-02 00:00:00');
        $this->merge($ps5, $merged);
        $this->fixture->execute(
            "INSERT INTO trophy_group (np_communication_id, group_id, name, detail, icon_url)
            VALUES (?, '001', 'More cars', 'An add-on.', 'cars.png')",
            [self::PS5]
        );
        $this->fixture->addTrophy(self::PS5, '001', 2, 'silver');
        $this->fixture->setUnobtainable(self::PS5, 2);
        $this->fixture->addTrophy(self::PS5, '001', 3, 'silver');
        $this->play(self::PS5, '7', [3 => '2025-05-05 00:00:00'], '2025-05-05 00:00:00');

        $update = $this->copier->copy($ps5, $merged)->update;

        $this->assertSame([2, 3], array_keys($update->trophies));
        $this->assertSame(
            [0 => 'default Platinum', 1 => 'default First', 2 => '001 silver 2', 3 => '001 silver 3'],
            $this->trophies(self::MERGED)
        );
        $this->assertSame([0 => 0, 1 => 1, 2 => 2, 3 => 3], $this->connections(self::PS5));
        $this->assertSame(
            [
                ['001', 'More cars', 'An add-on.', 'cars.png', 0, 1, 0, 0],
                ['default', 'default', '', '', 1, 0, 0, 1],
            ],
            $this->fixture->execute(
                'SELECT group_id, name, detail, icon_url, bronze, silver, gold, platinum
                FROM trophy_group WHERE np_communication_id = ? ORDER BY group_id',
                [self::MERGED]
            )->fetchAll(PDO::FETCH_NUM)
        );
        $this->assertSame(
            [0, 0, 1, 0],
            $this->fixture->execute(
                'SELECT tm.status FROM trophy t JOIN trophy_meta tm ON tm.trophy_id = t.id
                WHERE t.np_communication_id = ? ORDER BY t.order_id',
                [self::MERGED]
            )->fetchAll(PDO::FETCH_COLUMN)
        );
        $this->assertSame(
            [1, 1, 0, 1, 100, '2025-05-05 00:00:00', '2024-01-01 00:00:00', '2025-05-05 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        // The same trophies as before are a smaller part of the game.
        $this->assertSame(
            [1, 0, 0, 0, 33, '2024-02-02 00:00:00', '2024-02-02 00:00:00', '2024-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '8')
        );
        $this->assertSame(
            [
                ['GAME_MERGE', $ps5, $merged],
                ['GAME_COPY', $ps5, $merged],
                ['GAME_HISTORY_SNAPSHOT', $merged, null],
            ],
            $this->changelog()
        );
    }

    public function testNothingIsMixedUpWhenTheVersionHasAnotherOrder(): void
    {
        $ps5 = $this->addGame(self::PS5, [
            'default' => ['Platinum', 'Win', 'Lose'],
            '001' => ['Boat', 'Ship'],
            '002' => ['Car'],
        ]);
        $ps4 = $this->addGame(self::PS4, [
            'default' => ['Platinum', 'Lose', 'Win'],
            '001' => ['Car'],
            '002' => ['Boat', 'Ship'],
        ]);
        $merged = $this->addGame(self::MERGED, [
            'default' => ['Platinum', 'Win', 'Lose'],
            '001' => ['Boat', 'Ship'],
            '002' => ['Car'],
        ]);
        $this->merge($ps5, $merged);
        $this->merge($ps4, $merged, MergeMethod::Name);
        $trophies = $this->trophies(self::MERGED);
        $connections = $this->connections(self::PS4);
        $this->change('trophy', ['detail' => 'Win a race.'], [
            'np_communication_id' => self::PS4,
            'name' => 'Win',
        ]);

        $update = $this->copier->copy($ps4, $merged)->update;

        $this->assertSame($trophies, $this->trophies(self::MERGED));
        $this->assertSame($connections, $this->connections(self::PS4));
        $this->assertSame([1 => ['detail' => 'Win a race.']], $update->trophies);
        $this->assertSame(['001' => ['name' => '002'], '002' => ['name' => '001']], $update->groups);
    }

    public function testAVersionThatIsNotMergedYetIsMergedAsWell(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => ['Platinum', 'First', 'New']], ['platform' => 'PS5']);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']], ['platform' => 'PS4']);
        $this->play(self::PS5, '7', [1 => '2024-01-01 00:00:00', 2 => '2024-01-02 00:00:00'], '2024-01-02 00:00:00');

        $this->copier->copy($ps5, $merged);

        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS5));
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $this->connections(self::PS5));
        $this->assertSame(
            [2, 0, 0, 0, 99, '2024-01-02 00:00:00', '2024-01-01 00:00:00', '2024-01-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        $this->assertSame('PS4,PS5', $this->fixture->fetchValue('SELECT platform FROM trophy_title WHERE id = ?', [$merged]));
        $this->assertSame(['GAME_MERGE', 'GAME_COPY', 'GAME_HISTORY_SNAPSHOT'], array_column($this->changelog(), 0));
    }

    public function testPlayersGetNewTotalsWhenATrophyIsWorthSomethingElse(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => [['name' => 'First', 'type' => 'silver'], 'Second', 'Platinum']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First', 'Second', 'Platinum']]);
        $this->fixture->setUnobtainable(self::PS5, 1);
        $this->merge($ps5, $merged);
        $this->play(self::MERGED, '7', [0 => '2024-01-01 00:00:00', 1 => '2024-01-02 00:00:00'], '2024-01-02 00:00:00');
        $this->play(self::MERGED, '8', [2 => '2024-02-02 00:00:00'], '2024-02-02 00:00:00');

        $this->copier->copy($ps5, $merged);

        // 99 because the platinum is still missing.
        $this->assertSame(
            [0, 1, 0, 0, 99, '2024-01-02 00:00:00', '2024-01-01 00:00:00', '2024-01-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        $this->assertSame(
            [0, 0, 0, 1, 0, '2024-02-02 00:00:00', '2024-02-02 00:00:00', '2024-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '8')
        );
    }

    public function testCopyingTheSameTwiceLeavesNoTraces(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => ['Platinum', 'First', 'New']], ['icon_url' => 'new.png']);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']], ['icon_url' => 'old.png']);
        $this->copier->copy($ps5, $merged, false);
        $this->assertSame('old.png', $this->fixture->fetchValue('SELECT icon_url FROM trophy_title WHERE id = ?', [$merged]));
        $this->fixture->execute('DELETE FROM psn100_change');

        $this->assertTrue($this->copier->copy($ps5, $merged, false)->isEmpty());
        $this->assertSame([], $this->changelog());

        $this->assertSame(['icon_url' => 'new.png'], $this->copier->copy($ps5, $merged)->update->title);
        $this->assertSame(['GAME_COPY', 'GAME_HISTORY_SNAPSHOT'], array_column($this->changelog(), 0));
    }

    public function testAnotherGameIsRefused(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => ['Platinum', 'Boat', 'Car']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second']]);
        $otherMerged = $this->addGame(self::OTHER_MERGED, ['default' => ['Platinum', 'Boat', 'Car']]);

        $this->assertRefused(
            'Only 1 of the 3 trophies in the main list are in the merged game, so nothing was copied. '
                . 'Merge the games first.',
            fn () => $this->copier->copy($ps5, $merged)
        );
        $this->merge($ps5, $otherMerged);
        $this->assertRefused(
            'A child game can only have one parent. NPWR00005_00 is already merged into MERGE_000002.',
            fn () => $this->copier->copy($ps5, $merged)
        );
        $this->assertSame([0 => 'default Platinum', 1 => 'default First', 2 => 'default Second'], $this->trophies(self::MERGED));
    }

    public function testTrophiesThatWereSavedDuringTheCopyingAreNotForgotten(): void
    {
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First']]);
        $this->merge($ps5, $merged);
        $this->fixture->addTrophy(self::PS5, 'default', 1, 'bronze');
        $scan = MysqlTestDatabase::openSecondConnection();
        $progress = new PSN100\Merge\MergeProgress(static function (int $percent) use ($scan): void {
            if ($percent !== 10) {
                return;
            }

            // The scan has looked up the connections already, so it leaves the new trophy to the copying.
            $fixture = new MysqlTrophyFixture($scan);
            $fixture->earn(self::PS5, '7', [0 => '2024-01-01 00:00:00', 1 => '2024-01-02 00:00:00']);
            $fixture->earn(self::MERGED, '7', [0 => '2024-01-01 00:00:00']);
        });

        $this->copier->copy($ps5, $merged, progress: $progress);
        // The scan had to wait with the totals.
        new PSN100\TrophyCalculator($scan)->recalculateScannedTitle(self::PS5, '7', '2024-01-02 00:00:00');

        $this->assertSame(
            [2, 0, 0, 0, 100, '2024-01-02 00:00:00', '2024-01-01 00:00:00', '2024-01-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
    }

    private function merge(int $child, int $parent, MergeMethod $method = MergeMethod::Order): void
    {
        new GameMerger($this->database)->merge($child, $parent, $method);
    }
}
