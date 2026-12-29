<?php

declare(strict_types=1);

use PSN100\TrophyCalculator;
use PSN100\TrophyTotalsSql;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyCalculatorTest extends TestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string OTHER_TITLE = 'NPWR00002_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string PLAYER = '7';
    private const string OTHER_PLAYER = '8';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();
        $this->fixture = $database === null ? null : new MysqlTrophyFixture($database);
    }

    public function testScanCountsWhatThereIsToEarnAndWhatThePlayerHasEarned(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, [
            'default' => ['platinum', 'gold', 'silver', 'bronze', 'bronze'],
            '001' => ['silver', 'bronze'],
        ]);
        $this->fixture->setUnobtainable(self::TITLE, 4);
        $this->fixture->earn(self::TITLE, self::PLAYER, [
            1 => '2024-03-02 10:00:00',
            4 => '2024-03-01 09:00:00',
            5 => null,
            6 => '2024-04-05 12:00:00',
        ]);
        $this->fixture->execute(
            "INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            VALUES (?, ?, '2020-01-01 00:00:00', 5, 0)",
            [$this->fixture->trophyId(self::TITLE, 2), self::PLAYER]
        );

        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-04-05T12:30:00Z');

        $this->assertSame([[1, 1, 1, 1], [1, 1, 0, 0]], $this->fetchGroups(self::TITLE));
        $this->assertSame([2, 2, 1, 1], $this->fetchTitle(self::TITLE));
        // 135 of 180 points. The unobtainable trophy gives no points, but it was the first one earned.
        $this->assertSame(
            [1, 1, 1, 0, 75, '2024-04-05 12:30:00', '2024-03-01 09:00:00', '2024-04-05 12:00:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER)
        );
    }

    public function testScanSavesAPlayerWhoHasEarnedNothing(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze']]);

        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-04-05T12:30:00Z');

        $this->assertSame(
            [0, 0, 0, 0, 0, '2024-04-05 12:30:00', null, null],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER)
        );
    }

    public function testAccountIdsAbovePhpIntMaxStayExact(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze']]);
        $this->fixture->earn(self::TITLE, '9223372036854775809', [0 => '2024-01-01 00:00:00']);

        $this->calculator()->recalculateScannedTitle(self::TITLE, '9223372036854775809', '2024-01-01T00:00:00Z');
        $this->fixture->addTrophy(self::TITLE, 'default', 1, 'bronze');
        $this->calculator()->recalculateTitle(self::TITLE);

        $this->assertSame(
            ['9223372036854775809', 50],
            $this->fixture->execute('SELECT account_id, progress FROM trophy_title_player')->fetch(PDO::FETCH_NUM)
        );
    }

    public function testNewTrophiesChangeTheProgressOfEveryPlayerOfTheTitle(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['platinum', 'gold']]);
        $this->fixture->earn(self::TITLE, self::PLAYER, [0 => '2024-01-01 00:00:00', 1 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-01-01T00:00:00Z');
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::OTHER_PLAYER, '2024-01-01T00:00:00Z');
        $this->assertSame(100, $this->fetchProgress(self::TITLE, self::PLAYER));

        $this->fixture->addTrophy(self::TITLE, 'default', 2, 'gold');
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::OTHER_PLAYER, '2024-02-01T00:00:00Z');

        $this->assertSame([0, 0, 2, 1], $this->fetchTitle(self::TITLE));
        $this->assertSame(
            [0, 0, 1, 1, 50, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER)
        );
    }

    public function testInterruptedRecalculationIsFinishedByTheNextOne(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['gold', 'gold']]);
        $this->fixture->earn(self::TITLE, self::PLAYER, [0 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-01-01T00:00:00Z');
        $this->fixture->addTrophy(self::TITLE, 'default', 2, 'silver');
        $this->fixture->execute('UPDATE trophy_group SET silver = 1');

        $this->calculator()->recalculateTitle(self::TITLE);

        $this->assertSame([0, 1, 2, 0], $this->fetchTitle(self::TITLE));
        $this->assertSame(42, $this->fetchProgress(self::TITLE, self::PLAYER));
    }

    public function testProgressCanBeRepairedInATitleThatHasNotChanged(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['gold', 'gold']]);
        $this->fixture->earn(self::TITLE, self::PLAYER, [0 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-01-01T00:00:00Z');
        $this->fixture->execute('UPDATE trophy_title_player SET progress = 3');

        $this->calculator()->recalculateTitle(self::TITLE);
        $this->assertSame(3, $this->fetchProgress(self::TITLE, self::PLAYER));

        $this->calculator()->recalculateProgress(self::TITLE);
        $this->assertSame(50, $this->fetchProgress(self::TITLE, self::PLAYER));
    }

    public function testScannedTitleTakesTheGivenDateAndTheMergedTitleTheLatestOne(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->addMergedTitles();
        $this->fixture->earn(self::MERGED_TITLE, self::PLAYER, [0 => '2023-01-01 00:00:00', 1 => '2024-01-01 00:00:00']);
        $this->fixture->earn(self::TITLE, self::PLAYER, [1 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-05-05T00:00:00Z');

        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-04-04T00:00:00Z');

        $this->assertSame(
            [1, 0, 0, 0, 25, '2024-04-04 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER)
        );
        $this->assertSame([2, 1, 0, 0], $this->fetchTitle(self::MERGED_TITLE));
        $this->assertSame(
            [2, 0, 0, 0, 50, '2024-05-05 00:00:00', '2023-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::PLAYER)
        );
    }

    public function testMergedTitleIsCalculatedForEveryPlayerOfTheChild(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->addMergedTitles();
        $this->fixture->earn(self::TITLE, self::PLAYER, [2 => '2024-01-01 00:00:00']);
        $this->fixture->earn(self::MERGED_TITLE, self::PLAYER, [2 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::OTHER_TITLE, '9', '2024-01-01T00:00:00Z');
        $this->fixture->execute('DELETE FROM trophy_title_player WHERE np_communication_id = ?', [self::MERGED_TITLE]);
        $this->fixture->execute(
            "INSERT INTO trophy_title_player
                (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date)
            VALUES (?, 7, 0, 1, 0, 0, 50, '2024-01-01'), (?, 8, 0, 0, 0, 0, 0, '2024-02-02')",
            [self::TITLE, self::TITLE]
        );

        $progress = [];
        $this->calculator()->recalculateMergedTitle(
            self::MERGED_TITLE,
            self::TITLE,
            function (int $completed, int $total) use (&$progress): void {
                $progress[] = [$completed, $total];
            }
        );

        $this->assertSame([[2, 2]], $progress);
        $this->assertSame(
            [0, 1, 0, 0, 50, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::PLAYER)
        );
        $this->assertSame(
            [0, 0, 0, 0, 0, '2024-02-02 00:00:00', null, null],
            $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::OTHER_PLAYER)
        );
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, '9'));
    }

    public function testMergeCountsTrophiesThatWereSavedAfterItsTransactionBegan(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->addMergedTitles();
        $this->fixture->execute('INSERT INTO trophy_earned (trophy_id, account_id, earned) VALUES (?, 7, 0)', [
            $this->fixture->trophyId(self::MERGED_TITLE, 0),
        ]);
        $scan = new MysqlTrophyFixture(MysqlTestDatabase::openSecondConnection());

        $this->fixture->database->beginTransaction();
        $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_earned');
        $scan->execute('UPDATE trophy_earned SET earned = 1 WHERE account_id = 7');
        $scan->execute(
            "INSERT INTO trophy_title_player
                (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date)
            VALUES (?, 7, 1, 0, 0, 0, 25, '2024-01-01')",
            [self::TITLE]
        );
        $this->calculator()->recalculateMergedTitle(self::MERGED_TITLE, self::TITLE);
        $this->fixture->database->commit();

        $this->assertSame(25, $this->fetchProgress(self::MERGED_TITLE, self::PLAYER));
    }

    public function testStatusChangeRecalculatesTheTitleAndThoseWhoHaveEarnedTheTrophies(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'bronze', 'silver']]);
        $this->fixture->earn(self::TITLE, self::PLAYER, [0 => '2024-01-01 00:00:00', 1 => '2024-02-02 00:00:00']);
        $this->fixture->earn(self::TITLE, self::OTHER_PLAYER, [1 => '2024-01-01 00:00:00']);
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-02-02T00:00:00Z');
        $this->calculator()->recalculateScannedTitle(self::TITLE, self::OTHER_PLAYER, '2024-01-01T00:00:00Z');

        $this->fixture->setUnobtainable(self::TITLE, 0);
        $this->calculator()->recalculateChangedTrophies(self::TITLE, [$this->fixture->trophyId(self::TITLE, 0)]);

        $this->assertSame([1, 1, 0, 0], $this->fetchTitle(self::TITLE));
        $this->assertSame(
            [1, 0, 0, 0, 33, '2024-02-02 00:00:00', '2024-01-01 00:00:00', '2024-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER)
        );
        $this->assertSame(
            [1, 0, 0, 0, 33, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::OTHER_PLAYER)
        );
    }

    public function testInvalidDateIsRejectedBeforeAnythingIsSaved(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze']]);

        try {
            $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, 'not-a-date');
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertSame([0, 0, 0, 0], $this->fetchTitle(self::TITLE));
            $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::TITLE, self::PLAYER));
        }
    }

    public function testProgressIsTheShareOfThePointsRoundedDown(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $query = $this->fixture->database->prepare(
            'WITH RECURSIVE numbers AS (SELECT 0 AS n UNION ALL SELECT n + 1 FROM numbers WHERE n < 63)
            SELECT ttp.silver, ' . TrophyTotalsSql::PROGRESS . '
            FROM (SELECT n AS silver, 0 AS bronze, 0 AS gold, :earned_platinum AS platinum FROM numbers) AS ttp
            CROSS JOIN (SELECT :silver AS silver, 0 AS bronze, 0 AS gold, 1 AS platinum) AS tt
            WHERE ttp.silver <= tt.silver'
        );

        foreach (range(1, 63) as $silver) {
            foreach ([0, 1] as $earnedPlatinum) {
                $query->bindValue(':earned_platinum', $earnedPlatinum, PDO::PARAM_INT);
                $query->bindValue(':silver', $silver, PDO::PARAM_INT);
                $query->execute();

                foreach ($query->fetchAll(PDO::FETCH_NUM) as [$earned, $progress]) {
                    $expected = match (true) {
                        $earned === $silver => $earnedPlatinum === 1 ? 100 : 99,
                        $earned === 0 => 0,
                        default => max(1, intdiv($earned * 100, $silver)),
                    };
                    $this->assertSame($expected, (int) $progress, "{$earned} of {$silver}: {$progress}");
                }
            }
        }
    }

    public function testNothingToEarnCountsAsCompletedAndTheFirstPointAsOnePercent(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['platinum']]);
        $this->fixture->addTitle(self::OTHER_TITLE, ['default' => array_fill(0, 101, 'bronze')]);
        $this->fixture->earn(self::OTHER_TITLE, self::PLAYER, [0 => '2024-01-01 00:00:00']);

        $this->calculator()->recalculateScannedTitle(self::TITLE, self::PLAYER, '2024-01-01T00:00:00Z');
        $this->calculator()->recalculateScannedTitle(self::OTHER_TITLE, self::PLAYER, '2024-01-01T00:00:00Z');

        $this->assertSame(100, $this->fetchProgress(self::TITLE, self::PLAYER));
        $this->assertSame(1, $this->fetchProgress(self::OTHER_TITLE, self::PLAYER));
    }

    private function addMergedTitles(): void
    {
        foreach ([self::TITLE, self::OTHER_TITLE, self::MERGED_TITLE] as $title) {
            $this->fixture?->addTitle($title, ['default' => ['bronze', 'bronze', 'silver']]);
        }

        $this->fixture?->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture?->addMerge(self::OTHER_TITLE, self::MERGED_TITLE);
    }

    private function calculator(): TrophyCalculator
    {
        return new TrophyCalculator($this->fixture->database);
    }

    /**
     * @return list<list<int>> bronze, silver, gold and platinum of each group
     */
    private function fetchGroups(string $npCommunicationId): array
    {
        return $this->fixture
            ->execute(
                'SELECT bronze, silver, gold, platinum FROM trophy_group WHERE np_communication_id = ? ORDER BY id',
                [$npCommunicationId]
            )
            ->fetchAll(PDO::FETCH_NUM);
    }

    /**
     * @return list<int> bronze, silver, gold and platinum
     */
    private function fetchTitle(string $npCommunicationId): array
    {
        return $this->fixture
            ->execute('SELECT bronze, silver, gold, platinum FROM trophy_title WHERE np_communication_id = ?', [
                $npCommunicationId,
            ])
            ->fetch(PDO::FETCH_NUM);
    }

    private function fetchProgress(string $npCommunicationId, string $accountId): int
    {
        return (int) $this->fixture->fetchValue(
            'SELECT progress FROM trophy_title_player WHERE np_communication_id = ? AND account_id = ?',
            [$npCommunicationId, $accountId]
        );
    }
}
