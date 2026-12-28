<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanPrivacyService;
use PSN100\Cron\PlayerScanTrophySummaryAccessResult;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\PlayerStatus;

require_once __DIR__ . '/TestCase.php';

final class PlayerScanPrivacyServiceTest extends TestCase
{
    private const array ACCOUNT_TABLES = [
        'trophy_earned',
        'trophy_group_player',
        'trophy_title_player',
        'player_ranking',
        'player_report',
        'player_cheat_manual_flag',
    ];

    private string $now = '2026-01-10 12:00:00';

    private PDO $database;

    private PlayerScanPrivacyService $service;

    protected function setUp(): void
    {
        $database = new Pdo\Sqlite('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->createFunction('NOW', fn (): string => $this->now, 0);
        $this->database = $database;
        $this->database->exec('CREATE TABLE setting (id INTEGER PRIMARY KEY, scanning TEXT, scan_progress TEXT)');
        $this->database->exec('CREATE TABLE player_queue (online_id TEXT PRIMARY KEY)');
        $this->database->exec(
            'CREATE TABLE player (
                account_id INTEGER PRIMARY KEY,
                online_id TEXT NOT NULL,
                status INTEGER NOT NULL DEFAULT 99,
                last_updated_date TEXT,
                private_since TEXT
            )'
        );
        $this->database->exec('CREATE TABLE log (message TEXT NOT NULL)');

        $this->database->exec('CREATE TABLE cheat_rule (id INTEGER PRIMARY KEY, mode TEXT, is_active INTEGER)');
        $this->database->exec("INSERT INTO cheat_rule VALUES (1, 'auto', 1), (2, 'review', 1)");
        $this->database->exec('CREATE TABLE player_cheat_finding (account_id INTEGER, rule_id INTEGER)');

        foreach (self::ACCOUNT_TABLES as $table) {
            $this->database->exec("CREATE TABLE {$table} (account_id INTEGER NOT NULL)");
        }

        $this->service = new PlayerScanPrivacyService(
            $this->database,
            new WorkerScanCoordinator($this->database),
            static function (int $seconds): void {
            },
        );
    }

    public function testMarkAsPrivateByOnlineIdUpdatesStatusAndRemovesQueueEntry(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES (100, 'private-player', 99)"
        );
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('private-player')");

        $this->service->markAsPrivateByOnlineId('private-player');

        $status = $this->database->query("SELECT status FROM player WHERE online_id = 'private-player'")->fetchColumn();
        $queueCount = $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn();

        $this->assertSame((string) PlayerStatus::PRIVATE_PROFILE->value, (string) $status);
        $this->assertSame('0', (string) $queueCount);
    }

    public function testMarkAsPrivateByOnlineIdDoesNotOverrideFlaggedPlayers(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES (101, 'flagged-player', 1)"
        );

        $this->service->markAsPrivateByOnlineId('flagged-player');

        $status = $this->database->query("SELECT status FROM player WHERE online_id = 'flagged-player'")->fetchColumn();

        $this->assertSame((string) PlayerStatus::FLAGGED->value, (string) $status);
    }

    public function testDeletesAPlayerWhoIsStillPrivateAfterThreeMonths(): void
    {
        $this->insertPlayerWithTrophy();

        foreach (['2026-01-10 12:00:00', '2026-02-10 12:00:01', '2026-04-10 11:59:59'] as $now) {
            $this->markPrivateAt($now);
            $this->assertSame('2026-01-10 12:00:00', $this->privateSince());
        }

        $this->markPrivateAt('2026-04-10 12:00:00');

        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM player')->fetchColumn());
        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM trophy_earned')->fetchColumn());
    }

    public function testCheatersAreDeletedTooButTheRecordOfTheTagIsKept(): void
    {
        $this->insertPlayerWithTrophy();
        $this->database->exec('UPDATE player SET status = 1');
        $this->database->exec('INSERT INTO player_cheat_finding (account_id, rule_id) VALUES (400, 1)');
        $this->database->exec('INSERT INTO player_cheat_manual_flag (account_id) VALUES (400)');

        foreach (['2026-01-10 12:00:00', '2026-02-11 12:00:00'] as $now) {
            $this->markPrivateAt($now);
            $this->assertSame('2026-01-10 12:00:00', $this->privateSince());
            $this->assertSame(1, (int) $this->database->query('SELECT status FROM player')->fetchColumn());
        }

        $this->markPrivateAt('2026-04-11 12:00:00');

        foreach (['player' => 0, 'trophy_earned' => 0, 'player_cheat_finding' => 1, 'player_cheat_manual_flag' => 1] as $table => $rows) {
            $this->assertSame($rows, (int) $this->database->query("SELECT COUNT(*) FROM {$table}")->fetchColumn(), $table);
        }
    }

    public function testMissingAccountsAreDeletedAfterThreeMonths(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markMissingAt('2026-01-10 12:00:00');
        $this->assertSame(PlayerStatus::UNAVAILABLE->value, $this->playerStatus());

        $this->markMissingAt('2026-04-10 11:59:59');
        $this->assertSame('2026-01-10 12:00:00', $this->privateSince());

        $this->markMissingAt('2026-04-10 12:00:00');
        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM player')->fetchColumn());
        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM trophy_earned')->fetchColumn());
    }

    public function testPrivatePlayersWhoGoMissingStayPrivateAndKeepTheDate(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');
        $this->markMissingAt('2026-02-10 12:00:00');

        $this->assertSame(PlayerStatus::PRIVATE_PROFILE->value, $this->playerStatus());
        $this->assertSame('2026-01-10 12:00:00', $this->privateSince());
    }

    public function testMissingAccountThatIsPrivateWhenItReturnsKeepsTheDate(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markMissingAt('2026-01-10 12:00:00');
        $this->markPrivateAt('2026-02-10 12:00:00');

        $this->assertSame(PlayerStatus::PRIVATE_PROFILE->value, $this->playerStatus());
        $this->assertSame('2026-01-10 12:00:00', $this->privateSince());
    }

    private function markMissingAt(string $now): void
    {
        $this->now = $now;
        $this->service->markAsMissing('400', 'closed-player');
    }

    private function playerStatus(): int
    {
        return (int) $this->database->query('SELECT status FROM player')->fetchColumn();
    }

    public function testCountsFromZeroAgainWhenTheProfileWasPublicInBetween(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');
        $this->database->exec('UPDATE player SET status = 0');

        $this->markPrivateAt('2026-06-10 12:00:00');

        $this->assertSame('2026-06-10 12:00:00', $this->privateSince());
    }

    public function testPlayersPrivateBeforeTheDateWasStoredStartCountingNow(): void
    {
        $this->insertPlayerWithTrophy();
        $this->database->exec('UPDATE player SET status = 3');

        $this->markPrivateAt('2026-06-10 12:00:00');

        $this->assertSame('2026-06-10 12:00:00', $this->privateSince());
    }

    public function testDeletesByOnlineIdToo(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');

        $this->now = '2026-05-10 12:00:00';
        $this->service->markAsPrivateByOnlineId('closed-player');

        $this->assertSame(0, (int) $this->database->query('SELECT COUNT(*) FROM player')->fetchColumn());
    }

    public function testLogsAndKeepsThePlayerWhenTheDeletionFails(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');
        $this->database->exec(
            "CREATE TRIGGER fail_delete BEFORE DELETE ON trophy_earned BEGIN SELECT RAISE(ABORT, 'locked'); END"
        );

        $this->markPrivateAt('2026-05-10 12:00:00');

        $this->assertSame('2026-01-10 12:00:00', $this->privateSince());
        $this->assertStringContainsString(
            'Could not delete private or missing player (400)',
            (string) $this->database->query('SELECT message FROM log')->fetchColumn()
        );
    }

    private function insertPlayerWithTrophy(): void
    {
        $this->database->exec("INSERT INTO player (account_id, online_id, status) VALUES (400, 'closed-player', 0)");
        $this->database->exec('INSERT INTO trophy_earned (account_id) VALUES (400)');
    }

    private function markPrivateAt(string $now): void
    {
        $this->now = $now;
        $this->service->markAsPrivateByAccountId('400', 'closed-player');
    }

    private function privateSince(): ?string
    {
        $value = $this->database->query('SELECT private_since FROM player WHERE account_id = 400')->fetchColumn();

        return is_string($value) ? $value : null;
    }

    public function testMarkAsPrivateByAccountIdUpdatesStatusAndRemovesQueueEntry(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES (200, 'renamed-player', 99)"
        );
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('queue-name')");

        $this->service->markAsPrivateByAccountId('200', 'queue-name');

        $status = $this->database->query('SELECT status FROM player WHERE account_id = 200')->fetchColumn();
        $queueCount = $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn();

        $this->assertSame((string) PlayerStatus::PRIVATE_PROFILE->value, (string) $status);
        $this->assertSame('0', (string) $queueCount);
    }

    public function testResolveTrophySummaryLevelReturnsAccessibleLevel(): void
    {
        $result = $this->service->resolveTrophySummaryLevel($this->accessibleUser(), 1);

        $this->assertTrue($result->isAccessible());
        $this->assertSame(42, $result->level);
    }

    public function testAccessibleTrophiesEndTheRetentionPeriodEvenIfTheScanFailsLater(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');

        // The rest of the scan fails, so the status stays private.
        $this->service->resolveTrophySummaryLevel($this->accessibleUser(), 1);
        $this->assertSame(null, $this->privateSince());

        $this->markPrivateAt('2026-05-10 12:00:00');

        $this->assertSame('2026-05-10 12:00:00', $this->privateSince());
    }

    public function testDatabaseErrorIsNotMistakenForAPrivateProfile(): void
    {
        $this->insertPlayerWithTrophy();
        $this->markPrivateAt('2026-01-10 12:00:00');
        $this->now = '2026-05-10 12:00:00';
        $this->database->exec(
            "CREATE TRIGGER fail_reset BEFORE UPDATE ON player WHEN NEW.private_since IS NULL
            BEGIN SELECT RAISE(ABORT, 'lock wait timeout'); END"
        );

        $result = $this->service->resolveTrophySummaryLevel($this->accessibleUser(), 1);

        $this->assertTrue($result->shouldAbortScan());
        $this->assertSame(1, (int) $this->database->query('SELECT COUNT(*) FROM player')->fetchColumn());
        $this->assertSame(1, (int) $this->database->query('SELECT COUNT(*) FROM trophy_earned')->fetchColumn());
    }

    private function accessibleUser(): object
    {
        return new class {
            public function accountId(): string
            {
                return '400';
            }

            public function onlineId(): string
            {
                return 'closed-player';
            }

            public function trophySummary(): object
            {
                return new class {
                    public function level(): int
                    {
                        return 42;
                    }
                };
            }
        };
    }

    public function testResolveTrophySummaryLevelMarksPrivateAfterRetryFailure(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES (300, 'hidden-player', 99)"
        );
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('hidden-player')");

        $user = new class {
            public int $attempts = 0;

            public function accountId(): string
            {
                return '300';
            }

            public function onlineId(): string
            {
                return 'hidden-player';
            }

            public function trophySummary(): object
            {
                $this->attempts++;

                throw new RuntimeException('profile is private');
            }
        };

        $result = $this->service->resolveTrophySummaryLevel($user, 1);

        $this->assertTrue($result->isPrivateProfile());
        $status = $this->database->query('SELECT status FROM player WHERE account_id = 300')->fetchColumn();
        $queueCount = $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn();

        $this->assertSame((string) PlayerStatus::PRIVATE_PROFILE->value, (string) $status);
        $this->assertSame('0', (string) $queueCount);
        $this->assertSame(2, $user->attempts);
    }

    public function testResolveTrophySummaryLevelDoesNotMarkPrivateWhenPsnCannotBeReached(): void
    {
        $this->database->exec(
            "INSERT INTO player (account_id, online_id, status) VALUES (300, 'open-player', 0)"
        );
        $this->database->exec("INSERT INTO player_queue (online_id) VALUES ('open-player')");

        $failures = [
            new PsnConnectionException('cURL error 28: Operation timed out'),
            new PsnUnauthorizedException('Access token expired', new PsnHttpResponse(401, [], '')),
        ];

        foreach ($failures as $failure) {
            $user = new class ($failure) {
                public function __construct(private readonly Exception $failure)
                {
                }

                public function trophySummary(): object
                {
                    throw $this->failure;
                }
            };

            $result = $this->service->resolveTrophySummaryLevel($user, 1);

            $this->assertTrue($result->shouldAbortScan());
            $this->assertFalse($result->isPrivateProfile());
            $this->assertSame(
                (string) PlayerStatus::NORMAL->value,
                (string) $this->database->query('SELECT status FROM player WHERE account_id = 300')->fetchColumn()
            );
            $this->assertSame(
                '1',
                (string) $this->database->query('SELECT COUNT(*) FROM player_queue')->fetchColumn()
            );
        }
    }

    public function testTrophySummaryAccessResultHelpers(): void
    {
        $accessible = PlayerScanTrophySummaryAccessResult::accessible(10);
        $private = PlayerScanTrophySummaryAccessResult::privateProfile();
        $abort = PlayerScanTrophySummaryAccessResult::abortScan();

        $this->assertTrue($accessible->isAccessible());
        $this->assertFalse($accessible->isPrivateProfile());
        $this->assertFalse($accessible->shouldAbortScan());

        $this->assertTrue($private->isPrivateProfile());
        $this->assertFalse($private->isAccessible());
        $this->assertFalse($private->shouldAbortScan());

        $this->assertTrue($abort->shouldAbortScan());
        $this->assertFalse($abort->isAccessible());
        $this->assertFalse($abort->isPrivateProfile());
    }
}
