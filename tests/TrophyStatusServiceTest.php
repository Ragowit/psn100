<?php

declare(strict_types=1);

use PSN100\Admin\TrophyStatusService;
use PSN100\Catalog\CatalogChange;
use PSN100\Merge\MergeProgress;
use PSN100\TrophyCalculator;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class TrophyStatusServiceTest extends MysqlTestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string OTHER_TITLE = 'NPWR00002_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string PLAYER = '100';
    private const string OTHER_PLAYER = '200';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'silver'], '001' => ['bronze', 'gold']]);
        $this->fixture->addTitle(self::OTHER_TITLE, ['default' => ['bronze', 'bronze']]);
    }

    public function testChangesTheStatusTheTotalsAndTheChangelogOfEachGame(): void
    {
        $silver = $this->fixture->trophyId(self::TITLE, 1);
        $gold = $this->fixture->trophyId(self::TITLE, 3);
        $bronze = $this->fixture->trophyId(self::OTHER_TITLE, 0);

        $this->assertSame(
            [
                [self::TITLE, "silver 1 (trophy {$silver})", 'obtainable', 'unobtainable'],
                [self::TITLE, "gold 3 (trophy {$gold})", 'obtainable', 'unobtainable'],
                [self::OTHER_TITLE, "bronze 0 (trophy {$bronze})", 'obtainable', 'unobtainable'],
            ],
            $this->save([$bronze, $gold, $silver], TrophyMetaStatus::Unobtainable)
        );
        $this->assertSame([$silver, $gold, $bronze], $this->fetchUnobtainable());
        $this->assertSame([[2, 0, 0], [1, 0, 0]], $this->fetchTitles());
        $this->assertSame(
            [['GAME_UNOBTAINABLE', self::TITLE], ['GAME_UNOBTAINABLE', self::OTHER_TITLE]],
            $this->fetchChanges()
        );

        $this->assertSame(
            [[self::TITLE, "gold 3 (trophy {$gold})", 'unobtainable', 'obtainable']],
            $this->save([$gold], TrophyMetaStatus::Obtainable)
        );
        $this->assertSame([$silver, $bronze], $this->fetchUnobtainable());
        $this->assertSame([[2, 0, 1], [1, 0, 0]], $this->fetchTitles());
        $this->assertSame(['GAME_OBTAINABLE', self::TITLE], $this->fetchChanges()[2]);
    }

    public function testChangesNothingForTheTrophiesThatAlreadyHaveTheStatus(): void
    {
        $bronze = $this->fixture->trophyId(self::TITLE, 0);
        $gold = $this->fixture->trophyId(self::TITLE, 3);
        $other = $this->fixture->trophyId(self::OTHER_TITLE, 0);
        $this->save([$gold, $other], TrophyMetaStatus::Unobtainable);

        $this->assertSame(
            [[self::TITLE, "bronze 0 (trophy {$bronze})", 'obtainable', 'unobtainable']],
            $this->save([$bronze, $gold, $other], TrophyMetaStatus::Unobtainable)
        );
        $this->assertSame([], $this->save([$bronze, $gold], TrophyMetaStatus::Unobtainable));
        $this->assertSame(
            [
                ['GAME_UNOBTAINABLE', self::TITLE],
                ['GAME_UNOBTAINABLE', self::OTHER_TITLE],
                ['GAME_UNOBTAINABLE', self::TITLE],
            ],
            $this->fetchChanges()
        );
    }

    public function testAMergedGameFollowsWhenAllOfItsVersionsHaveTheStatus(): void
    {
        $this->mergeTitles();
        // The version of another merged game keeps its trophies.
        $this->fixture->addTitle('MERGE_000002', ['default' => ['bronze', 'silver']]);
        $this->fixture->addTitle('NPWR00003_00', ['default' => ['bronze', 'silver']]);
        $this->fixture->addMerge('NPWR00003_00', 'MERGE_000002');
        $steps = [
            'Only one version has the gold trophy. Both have the bronze one.' => [
                [self::TITLE => [0, 3]], TrophyMetaStatus::Unobtainable, [3], [0],
            ],
            'The other version is the last one.' => [
                [self::OTHER_TITLE => [0]], TrophyMetaStatus::Unobtainable, [0, 3], [],
            ],
            'Both versions at once.' => [
                [self::TITLE => [1], self::OTHER_TITLE => [1]], TrophyMetaStatus::Unobtainable, [0, 1, 3], [],
            ],
            'The merged game waits for the other version.' => [
                [self::TITLE => [1, 3]], TrophyMetaStatus::Obtainable, [0, 1], [1],
            ],
            'No version has it any more.' => [[self::OTHER_TITLE => [1]], TrophyMetaStatus::Obtainable, [0], []],
            'The versions do not follow the merged game.' => [
                [self::MERGED_TITLE => [0]], TrophyMetaStatus::Obtainable, [], [],
            ],
            'The versions have the status already.' => [
                [self::TITLE => [0], self::OTHER_TITLE => [0]], TrophyMetaStatus::Unobtainable, [0], [],
            ],
        ];

        foreach ($steps as $case => [$titles, $status, $unobtainable, $others]) {
            $trophyIds = array_merge(...array_map($this->findTrophyIds(...), array_keys($titles), $titles));
            $this->save($trophyIds, $status);

            $this->assertSame(
                $this->findTrophyIds(self::MERGED_TITLE, $unobtainable),
                array_values(array_intersect(
                    $this->fetchUnobtainable(),
                    $this->findTrophyIds(self::MERGED_TITLE, [0, 1, 2, 3])
                )),
                $case
            );
            $this->assertSame(
                $others === [] ? [] : [self::MERGED_TITLE => $this->findTrophyIds(self::MERGED_TITLE, $others)],
                new TrophyStatusService($this->database)->findOtherMergedTrophies($trophyIds, $status),
                $case
            );
        }
    }

    public function testCountsAndTellsWhatChangesInTheMergedGame(): void
    {
        $this->mergeTitles();
        $gold = $this->fixture->trophyId(self::TITLE, 3);
        $mergedGold = $this->fixture->trophyId(self::MERGED_TITLE, 3);

        $this->assertSame(
            [
                [self::TITLE, "gold 3 (trophy {$gold})", 'obtainable', 'unobtainable'],
                [self::MERGED_TITLE, "gold 3 (trophy {$mergedGold})", 'obtainable', 'unobtainable'],
            ],
            $this->save([$gold], TrophyMetaStatus::Unobtainable)
        );
        $this->assertSame([[2, 1, 0], [2, 1, 0], [0, 0, 0]], $this->fetchTitles());
        $this->assertSame(
            [['GAME_UNOBTAINABLE', self::TITLE], ['GAME_UNOBTAINABLE', self::MERGED_TITLE]],
            $this->fetchChanges()
        );
    }

    public function testCountsAgainWhatThePlayersHaveEarned(): void
    {
        foreach ([self::PLAYER => [0, 3], self::OTHER_PLAYER => [0]] as $player => $orderIds) {
            $this->fixture->earn(self::TITLE, (string) $player, array_fill_keys($orderIds, '2026-01-01 00:00:00'));
            new TrophyCalculator($this->database)
                ->recalculateScannedTitle(self::TITLE, (string) $player, '2026-01-02 00:00:00');
        }

        $progress = [];
        new TrophyStatusService($this->database)->save(
            [$this->fixture->trophyId(self::TITLE, 3)],
            TrophyMetaStatus::Unobtainable,
            new MergeProgress(static function (int $percent, string $message) use (&$progress): void {
                $progress[] = [$percent, $message];
            })
        );

        // Without the gold trophy there are 15 + 30 + 15 points in the game.
        $this->assertSame([1, 0, 25], $this->fetchPlayer(self::PLAYER));
        $this->assertSame([1, 0, 25], $this->fetchPlayer(self::OTHER_PLAYER));
        $this->assertSame(
            [[5, 'Waiting for the scans of the game…'], [95, 'Updating the players… (1/1)']],
            $progress
        );
    }

    public function testChangesNothingWhenOneOfTheTrophiesIsMissing(): void
    {
        $this->assertFails('There is no trophy with id 999999998 or 999999999.', fn () => $this->save(
            [$this->fixture->trophyId(self::TITLE, 0), 999999998, 999999999],
            TrophyMetaStatus::Unobtainable
        ));
        $this->assertSame([], $this->fetchUnobtainable());
        $this->assertSame([], $this->fetchChanges());
    }

    public function testSavesNothingWhenSomethingFails(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('psn100_change', static fn () => throw new PDOException('Lost connection'), 2);
        $trophyIds = [$this->fixture->trophyId(self::TITLE, 0), $this->fixture->trophyId(self::OTHER_TITLE, 0)];

        $this->assertFails('Lost connection', static fn () => new TrophyStatusService($connection)->save(
            $trophyIds,
            TrophyMetaStatus::Unobtainable,
            new MergeProgress()
        ));
        $this->assertSame([], $this->fetchUnobtainable());
        $this->assertSame([[0, 0, 0], [0, 0, 0]], $this->fetchTitles());
        $this->assertSame([], $this->fetchChanges());
    }

    public function testWaitsForAScanOfTheGameOrOfTheMergedGame(): void
    {
        $this->mergeTitles();
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $waits = [];
        $service = new TrophyStatusService($connection, function (int $seconds) use (&$waits): void {
            $waits[] = $seconds;
            $this->database->commit();
        });

        foreach ([self::TITLE, self::MERGED_TITLE] as $orderId => $title) {
            $this->database->beginTransaction();
            $this->fixture->execute(
                'SELECT 1 FROM trophy_title_meta WHERE np_communication_id = ? FOR SHARE',
                [$title]
            );
            $trophyId = $this->fixture->trophyId(self::TITLE, $orderId);

            $this->assertCount(1, $service->save([$trophyId], TrophyMetaStatus::Unobtainable, new MergeProgress()));
            $this->assertCount($orderId + 1, $waits);
        }

        $this->assertSame([5, 5], $waits);
        $this->assertCount(2, $this->fetchChanges());
    }

    public function testFindsTheTrophiesInAGame(): void
    {
        $service = new TrophyStatusService($this->database);
        $gameId = $this->fixture->fetchValue(
            'SELECT id FROM trophy_title WHERE np_communication_id = ?',
            [self::OTHER_TITLE]
        );

        $this->assertSame(
            [$this->fixture->trophyId(self::OTHER_TITLE, 0), $this->fixture->trophyId(self::OTHER_TITLE, 1)],
            $service->findTrophyIds($gameId)
        );
        $this->assertFails(
            'There is no game with id 999999999 that has trophies.',
            static fn () => $service->findTrophyIds(999999999)
        );
    }

    /**
     * @param list<int> $orderIds
     * @return list<int>
     */
    private function findTrophyIds(string $title, array $orderIds): array
    {
        return array_map(fn (int $orderId): int => $this->fixture->trophyId($title, $orderId), $orderIds);
    }

    /**
     * Both titles become versions of a merged game with the trophies of the first one.
     */
    private function mergeTitles(): void
    {
        $this->fixture->addTitle(self::MERGED_TITLE, ['default' => ['bronze', 'silver'], '001' => ['bronze', 'gold']]);
        $this->fixture->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture->addMerge(self::OTHER_TITLE, self::MERGED_TITLE);
    }

    /**
     * @param non-empty-list<int> $trophyIds
     * @return list<list<?string>>
     */
    private function save(array $trophyIds, TrophyMetaStatus $status): array
    {
        return array_map(
            static fn (CatalogChange $change): array => array_values(get_object_vars($change)),
            new TrophyStatusService($this->database)->save($trophyIds, $status, new MergeProgress())
        );
    }

    private function assertFails(string $message, Closure $work): void
    {
        try {
            $work();
        } catch (RuntimeException $exception) {
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail("It didn't fail: {$message}");
    }

    /**
     * @return array{int, int, int} bronze, gold and progress
     */
    private function fetchPlayer(string $accountId): array
    {
        return $this->fixture->execute(
            'SELECT bronze, gold, progress
            FROM trophy_title_player
            WHERE np_communication_id = ? AND account_id = ?',
            [self::TITLE, $accountId]
        )->fetch(PDO::FETCH_NUM);
    }

    /**
     * @return list<int>
     */
    private function fetchUnobtainable(): array
    {
        return $this->fixture
            ->execute('SELECT trophy_id FROM trophy_meta WHERE status = 1 ORDER BY trophy_id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<list<int>> bronze, silver and gold of each title
     */
    private function fetchTitles(): array
    {
        return $this->fixture
            ->execute('SELECT bronze, silver, gold FROM trophy_title ORDER BY np_communication_id')
            ->fetchAll(PDO::FETCH_NUM);
    }

    /**
     * @return list<list<string>> change type and NP communication ID of the game
     */
    private function fetchChanges(): array
    {
        return $this->fixture
            ->execute(
                'SELECT psn100_change.change_type, trophy_title.np_communication_id
                FROM psn100_change
                LEFT JOIN trophy_title ON trophy_title.id = psn100_change.param_1
                ORDER BY psn100_change.id'
            )
            ->fetchAll(PDO::FETCH_NUM);
    }
}
