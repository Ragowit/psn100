<?php

declare(strict_types=1);

use PSN100\Admin\AdminNavigation;
use PSN100\Admin\AdminNavigationItem;
use PSN100\Admin\AdminPendingTask;
use PSN100\Admin\AdminPendingTaskService;
use PSN100\PlayerStatus;
use PSN100\PsnpPlusClient;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class AdminPendingTaskServiceTest extends MysqlTestCase
{
    private MysqlTrophyFixture $fixture;

    private string $cacheFile;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        PsnpPlusClient::clearCachedList();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->cacheFile = sys_get_temp_dir() . '/admin-pending-' . uniqid('', true) . '.json';
    }

    #[\Override]
    protected function tearDown(): void
    {
        PsnpPlusClient::clearCachedList();
        if (is_file($this->cacheFile)) {
            unlink($this->cacheFile);
        }
    }

    public function testCountsAreZeroWhenNothingWaits(): void
    {
        $this->assertSame(0, $this->count(AdminPendingTask::CheatReview));
        $this->assertSame(0, $this->count(AdminPendingTask::IgdbSuggestion));
        $this->assertSame(0, $this->count(AdminPendingTask::LogEntry));
        $this->assertSame(0, $this->count(AdminPendingTask::MergeDifference));
        $this->assertSame(0, $this->count(AdminPendingTask::PlayerReport));
    }

    public function testIgdbSuggestionsAreCountedPerTrophyList(): void
    {
        $this->fixture->addTitle('NPWR00001_00', []);
        $this->fixture->addTitle('NPWR00002_00', []);
        $this->database->exec(
            "INSERT INTO igdb_submission (np_communication_id, kind, ip_address) VALUES
                ('NPWR00001_00', 1, '192.0.2.1'), ('NPWR00001_00', 1, '192.0.2.2'), ('NPWR00002_00', 1, '192.0.2.1')"
        );

        $this->assertSame(2, $this->count(AdminPendingTask::IgdbSuggestion));
    }

    public function testLogEntriesAreCounted(): void
    {
        $this->database->exec("INSERT INTO log (message) VALUES ('One'), ('Two'), ('Three')");

        $this->assertSame(3, $this->count(AdminPendingTask::LogEntry));
    }

    public function testMergedGamesAreCountedWhenAVersionHasNewTrophies(): void
    {
        foreach (['MERGE_000001' => 'NPWR00001_00', 'MERGE_000002' => 'NPWR00002_00'] as $game => $version) {
            $this->fixture->addTitle($game, ['default' => ['bronze']]);
            $this->fixture->addTitle($version, ['default' => ['bronze']]);
            $this->fixture->addMerge($version, $game);
        }

        $this->fixture->addTrophy('NPWR00002_00', 'default', 1, 'gold');

        $this->assertSame(1, $this->count(AdminPendingTask::MergeDifference));
    }

    public function testReportsForUnknownPlayersAreNotCounted(): void
    {
        $this->fixture->addPlayer('1');
        $this->database->exec(
            "INSERT INTO player_report (account_id, ip_address, explanation) VALUES
                (1, '192.0.2.1', ''), (1, '192.0.2.2', ''), (99, '192.0.2.1', '')"
        );

        $this->assertSame(2, $this->count(AdminPendingTask::PlayerReport));
    }

    public function testOnlyUnflaggedPlayersMatchedByReviewRulesAloneNeedReview(): void
    {
        $review = $this->insertRule('review', 1);
        $secondReview = $this->insertRule('review', 1);
        $inactiveReview = $this->insertRule('review', 0);
        $auto = $this->insertRule('auto', 1);

        foreach (['1', '2', '3', '4'] as $accountId) {
            $this->fixture->addPlayer($accountId);
        }

        $this->fixture->execute('UPDATE player SET status = ? WHERE account_id = 2', [PlayerStatus::FLAGGED->value]);

        foreach (
            [
                [1, $review], [1, $secondReview], [2, $review], [3, $inactiveReview], [4, $review], [4, $auto],
                [5, $review], // No player row: the kept record of a deleted cheater.
            ] as [$accountId, $ruleId]
        ) {
            $this->fixture->execute(
                "INSERT INTO player_cheat_finding (account_id, rule_id, np_communication_id)
                VALUES (?, ?, 'NPWR00001_00')",
                [$accountId, $ruleId]
            );
        }

        $this->assertSame(1, $this->count(AdminPendingTask::CheatReview));
    }

    public function testPsnpPlusCountsEveryGameListedOnItsPage(): void
    {
        // 1: same on both sides, 2: differs, 3: not on the PSNP+ list, 999: unknown PSNProfiles ID.
        foreach ([1, 2, 3] as $id) {
            $np = sprintf('NPWR%05d_00', $id);
            $this->fixture->addTitle($np, ['default' => ['bronze']]);
            $this->fixture->setUnobtainable($np, 0);
            $this->fixture->execute(
                'UPDATE trophy_title_meta SET psnprofiles_id = ? WHERE np_communication_id = ?',
                [100 + $id, $np]
            );
        }
        $this->writeCache([101 => ['trophies' => [1]], 102 => ['trophies' => [2]], 999 => ['trophies' => [1]]]);

        $this->assertSame(3, $this->count(AdminPendingTask::PsnpPlusDifference));
    }

    public function testPsnpPlusIsUnknownWithoutCachedListAndNothingIsDownloaded(): void
    {
        $client = new class ($this->cacheFile, false) extends PsnpPlusClient {
            public int $downloadCalls = 0;

            protected function downloadListJson(): string
            {
                $this->downloadCalls++;

                return '{"list":{}}';
            }
        };
        $service = new AdminPendingTaskService($this->database, $client);

        $this->assertSame(null, $service->count(AdminPendingTask::PsnpPlusDifference));
        $this->assertSame(0, $client->downloadCalls);
    }

    public function testFailingCountIsUnknownAndLogged(): void
    {
        $database = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $database->interruptBefore('FROM log', static fn (): never => throw new PDOException('The table is broken.'));
        $errorLog = $this->cacheFile . '.log';
        $previous = ini_set('error_log', $errorLog);

        try {
            $count = new AdminPendingTaskService($database)->count(AdminPendingTask::LogEntry);
            $logged = (string) file_get_contents($errorLog);
        } finally {
            ini_set('error_log', (string) $previous);
            if (is_file($errorLog)) {
                unlink($errorLog);
            }
        }

        $this->assertSame(null, $count);
        $this->assertStringContainsString(
            'Unable to count pending admin task LogEntry: The table is broken.',
            $logged
        );
    }

    public function testNavigationLinksEveryTaskToItsPage(): void
    {
        $hrefs = [];
        foreach (new AdminNavigation()->getItems() as $item) {
            if ($item->getPendingTask() !== null) {
                $hrefs[$item->getPendingTask()->name] = $item->getHref();
            }
        }

        $this->assertSame(
            [
                'CheatReview' => '/admin/cheat-detection.php',
                'IgdbSuggestion' => '/admin/igdb.php',
                'LogEntry' => '/admin/log.php',
                'MergeDifference' => '/admin/merge-differences.php',
                'PsnpPlusDifference' => '/admin/psnp-plus.php',
                'PlayerReport' => '/admin/report.php',
            ],
            $hrefs
        );
        $this->assertSame(null, new AdminNavigationItem('Workers', '/admin/workers.php')->getPendingTask());
    }

    private function count(AdminPendingTask $task): ?int
    {
        return new AdminPendingTaskService($this->database, new PsnpPlusClient($this->cacheFile, false))
            ->count($task);
    }

    private function insertRule(string $mode, int $isActive): int
    {
        $this->fixture->execute(
            "INSERT INTO cheat_rule (rule_type, mode, is_active, np_communication_id, label, order_id, note)
            VALUES ('unobtainable', ?, ?, 'NPWR00001_00', 'Game', 1, '')",
            [$mode, $isActive]
        );

        return (int) $this->database->lastInsertId();
    }

    /**
     * @param array<int, array{trophies: list<int>}> $list
     */
    private function writeCache(array $list): void
    {
        file_put_contents($this->cacheFile, json_encode(['list' => $list], JSON_THROW_ON_ERROR));
    }
}
