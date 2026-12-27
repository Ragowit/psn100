<?php

declare(strict_types=1);

use PSN100\Admin\AdminNavigation;
use PSN100\Admin\AdminNavigationItem;
use PSN100\Admin\AdminPendingTask;
use PSN100\Admin\AdminPendingTaskService;
use PSN100\PlayerStatus;
use PSN100\PsnpPlusClient;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';

final class AdminPendingTaskServiceTest extends TestCase
{
    private PDO $database;

    private string $cacheFile;

    protected function setUp(): void
    {
        PsnpPlusClient::clearCachedList();
        $this->cacheFile = sys_get_temp_dir() . '/admin-pending-' . uniqid('', true) . '.json';

        $this->database = CheatDetectionTestDatabase::create();
        $this->database->exec(
            <<<'SQL'
            CREATE TABLE igdb_submission (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL);
            CREATE TABLE player_report (report_id INTEGER PRIMARY KEY, account_id INTEGER NOT NULL);
            CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, psnprofiles_id INTEGER);
            CREATE TABLE trophy_meta (trophy_id INTEGER PRIMARY KEY, status INTEGER NOT NULL DEFAULT 0);
            SQL
        );
    }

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
        $this->assertSame(0, $this->count(AdminPendingTask::PlayerReport));
    }

    public function testIgdbSuggestionsAreCountedPerTrophyList(): void
    {
        $this->database->exec(
            "INSERT INTO igdb_submission (np_communication_id) VALUES
                ('NPWR00001_00'), ('NPWR00001_00'), ('NPWR00002_00')"
        );

        $this->assertSame(2, $this->count(AdminPendingTask::IgdbSuggestion));
    }

    public function testLogEntriesAreCounted(): void
    {
        $this->database->exec("INSERT INTO log (message) VALUES ('One'), ('Two'), ('Three')");

        $this->assertSame(3, $this->count(AdminPendingTask::LogEntry));
    }

    public function testReportsForUnknownPlayersAreNotCounted(): void
    {
        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'Reported');
        $this->database->exec('INSERT INTO player_report (account_id) VALUES (1), (1), (99)');

        $this->assertSame(2, $this->count(AdminPendingTask::PlayerReport));
    }

    public function testOnlyUnflaggedPlayersMatchedByReviewRulesAloneNeedReview(): void
    {
        $review = $this->insertRule('review', 1);
        $secondReview = $this->insertRule('review', 1);
        $inactiveReview = $this->insertRule('review', 0);
        $auto = $this->insertRule('auto', 1);

        CheatDetectionTestDatabase::addPlayer($this->database, 1, 'NeedsReview');
        CheatDetectionTestDatabase::addPlayer($this->database, 2, 'Flagged', PlayerStatus::FLAGGED->value);
        CheatDetectionTestDatabase::addPlayer($this->database, 3, 'InactiveRule');
        CheatDetectionTestDatabase::addPlayer($this->database, 4, 'AutoRule');

        foreach (
            [
                [1, $review], [1, $secondReview], [2, $review], [3, $inactiveReview], [4, $review], [4, $auto],
                [5, $review], // No player row: the kept record of a deleted cheater.
            ] as [$accountId, $ruleId]
        ) {
            $this->database
                ->prepare(
                    'INSERT INTO player_cheat_finding (account_id, rule_id, np_communication_id) VALUES (?, ?, ?)'
                )
                ->execute([$accountId, $ruleId, 'NPWR00001_00']);
        }

        $this->assertSame(1, $this->count(AdminPendingTask::CheatReview));
    }

    public function testPsnpPlusCountsEveryGameListedOnItsPage(): void
    {
        // 1: same on both sides, 2: differs, 3: not on the PSNP+ list, 999: unknown PSNProfiles ID.
        foreach ([1, 2, 3] as $id) {
            $np = sprintf('NPWR%05d_00', $id);
            CheatDetectionTestDatabase::addGame($this->database, $id, $np, 'Game ' . $id);
            $this->database->prepare('INSERT INTO trophy_title_meta VALUES (?, ?)')->execute([$np, 100 + $id]);
            $trophyId = CheatDetectionTestDatabase::addTrophy($this->database, $np, 0);
            $this->database->prepare('INSERT INTO trophy_meta VALUES (?, 1)')->execute([$trophyId]);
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
        $this->database->exec('DROP TABLE igdb_submission');
        $errorLog = $this->cacheFile . '.log';
        $previous = ini_set('error_log', $errorLog);

        try {
            $count = $this->count(AdminPendingTask::IgdbSuggestion);
            $logged = (string) file_get_contents($errorLog);
        } finally {
            ini_set('error_log', (string) $previous);
            if (is_file($errorLog)) {
                unlink($errorLog);
            }
        }

        $this->assertSame(null, $count);
        $this->assertTrue(str_contains($logged, 'Unable to count pending admin task IgdbSuggestion'));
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
        return CheatDetectionTestDatabase::insertRule($this->database, [
            'rule_type' => 'unobtainable',
            'mode' => $mode,
            'is_active' => $isActive,
            'np_communication_id' => 'NPWR00001_00',
            'label' => 'Game',
            'order_id' => 1,
        ]);
    }

    /**
     * @param array<int, array{trophies: list<int>}> $list
     */
    private function writeCache(array $list): void
    {
        file_put_contents($this->cacheFile, json_encode(['list' => $list], JSON_THROW_ON_ERROR));
    }
}
