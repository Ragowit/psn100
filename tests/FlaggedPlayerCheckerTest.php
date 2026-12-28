<?php

declare(strict_types=1);

use PSN100\Cron\FlaggedPlayerChecker;
use PSN100\Cron\PlayerScanPrivacyService;
use PSN100\Cron\PlayerScanProfileSynchronizer;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/FakePsnHttpTransport.php';

final class FlaggedPlayerCheckerTest extends TestCase
{
    private const string OLD_DATE = '2020-01-01 00:00:00';
    private const string NOW = '2026-01-10 12:00:00';

    /** Times the client sends a request that fails at Sony. */
    private const int ATTEMPTS = 3;

    private PDO $database;
    private FlaggedPlayerChecker $checker;
    private FakePsnHttpTransport $transport;

    protected function setUp(): void
    {
        $database = new Pdo\Sqlite('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->createFunction('NOW', static fn (): string => self::NOW, 0);
        $this->database = $database;
        $database->exec(
            "CREATE TABLE log (message TEXT NOT NULL);
            CREATE TABLE setting (id INTEGER PRIMARY KEY, scanning TEXT, scan_progress TEXT);
            INSERT INTO setting (id, scanning) VALUES (1, 'Cheater');
            CREATE TABLE player_queue (online_id TEXT PRIMARY KEY);
            INSERT INTO player_queue VALUES ('Cheater');
            CREATE TABLE player_opt_out (account_id INTEGER PRIMARY KEY);
            CREATE TABLE cheat_rule (id INTEGER PRIMARY KEY, mode TEXT, is_active INTEGER);
            INSERT INTO cheat_rule VALUES (1, 'auto', 1);
            CREATE TABLE player_cheat_finding (account_id INTEGER, rule_id INTEGER);
            INSERT INTO player_cheat_finding VALUES (100, 1);
            CREATE TABLE player (
                account_id INTEGER PRIMARY KEY,
                online_id TEXT,
                status INTEGER,
                last_updated_date TEXT,
                private_since TEXT
            );
            INSERT INTO player VALUES
                (100, 'Cheater', 1, '" . self::OLD_DATE . "', NULL),
                (200, 'Normal', 0, '" . self::OLD_DATE . "', NULL);"
        );

        foreach (
            [
                'trophy_earned',
                'trophy_group_player',
                'trophy_title_player',
                'player_ranking',
                'player_report',
                'player_cheat_manual_flag',
            ] as $table
        ) {
            $database->exec("CREATE TABLE {$table} (account_id INTEGER)");
        }

        $sleeper = static function (int $seconds): void {
        };
        $coordinator = new WorkerScanCoordinator($database);
        $this->checker = new FlaggedPlayerChecker(
            $database,
            $coordinator,
            new PlayerScanProfileSynchronizer(
                $database,
                $coordinator,
                sleeper: $sleeper,
            ),
            new PlayerScanPrivacyService($database, $coordinator, $sleeper),
            $sleeper,
        );
    }

    public function testOnlyFlaggedPlayersAreHandled(): void
    {
        $this->assertTrue($this->checker->isFlagged('100'));
        $this->assertFalse($this->checker->isFlagged('200'));
        $this->assertFalse($this->checker->isFlagged('300'));
    }

    public function testPublicProfileOnlyGetsANewCheckDate(): void
    {
        $this->check('Hello');

        $this->assertSame([1, self::NOW, null], $this->player());
        $this->assertSame(0, $this->count('player_queue'));
        $this->assertSame('1', (string) $this->database->query('SELECT scanning FROM setting')->fetchColumn());
    }

    public function testPrivateProfileStartsTheRetentionPeriodAndKeepsTheTag(): void
    {
        $this->check('', new PsnHttpResponse(403, [], '{}'));

        $this->assertSame([1, self::NOW, self::NOW], $this->player());
    }

    public function testOptOutDeletesThePlayerButKeepsTheFinding(): void
    {
        $this->check('psn100 optout');

        $this->assertSame(1, $this->count('player'), 'Only the other player is left.');
        $this->assertSame(1, $this->count('player_opt_out'));
        $this->assertSame(1, $this->count('player_cheat_finding'));
    }

    public function testMissingAccountStartsTheRetentionPeriodAndKeepsTheTag(): void
    {
        $this->check(new PsnHttpResponse(404, [], '{}'));

        $this->assertSame([1, self::NOW, self::NOW], $this->player());
        $this->assertSame(0, $this->count('player_queue'));
    }

    public function testSingleNotFoundAnswerIsNotTrusted(): void
    {
        $this->check('Hello', firstAnswer: new PsnHttpResponse(404, [], '{}'));

        $this->assertSame([1, self::NOW, null], $this->player());
        $this->assertCount(3, $this->transport->urls);
    }

    public function testOtherFailuresWaitForTheNextMonth(): void
    {
        $this->check(new PsnHttpResponse(403, [], '{}'));

        $this->assertSame([1, self::NOW, null], $this->player());
    }

    public function testRetriesSoonWhenPsnCannotBeReached(): void
    {
        $this->check(new PsnHttpResponse(401, [], '{}'));

        $this->assertSame([1, self::OLD_DATE, null], $this->player());
    }

    public function testInvalidResponseIsTriedAgainAndThenPostponedToTheNextDay(): void
    {
        foreach ([new PsnHttpResponse(200, [], '{}'), new PsnHttpResponse(500, [], '{}')] as $answer) {
            $this->setUp();
            $this->check($answer);

            // Only the server error is worth repeating at once.
            $this->assertCount($answer->isSuccessful() ? 2 : 2 * self::ATTEMPTS, $this->transport->urls);
            $this->assertSame([1, '2025-12-11 12:00:00', null], $this->player());
        }
    }

    private function check(
        string|PsnHttpResponse $profile,
        ?PsnHttpResponse $trophyFailure = null,
        ?PsnHttpResponse $firstAnswer = null,
    ): void {
        if (is_string($profile)) {
            $summary = $trophyFailure ?? FakePsnHttpTransport::json([
                'trophyLevel' => 1,
                'earnedTrophies' => ['bronze' => 0, 'silver' => 0, 'gold' => 0, 'platinum' => 0],
            ]);
            // A failure is checked once more before the profile counts as private.
            $answers = [
                FakePsnHttpTransport::json(['onlineId' => 'Cheater', 'aboutMe' => $profile, 'isPlus' => false]),
                $summary,
                $summary,
            ];
        } else {
            $answers = array_fill(0, 2 * self::ATTEMPTS, $profile);
        }

        if ($firstAnswer !== null) {
            array_unshift($answers, $firstAnswer);
        }

        $this->transport = new FakePsnHttpTransport($answers);
        $client = new PsnClient('token', $this->transport, static function (int $seconds): void {
        });

        $this->checker->check($client, '100', 'Cheater', 1);
    }

    /**
     * @return array{int, ?string, ?string}
     */
    private function player(): array
    {
        $row = $this->database
            ->query('SELECT status, last_updated_date, private_since FROM player WHERE account_id = 100')
            ->fetch(PDO::FETCH_NUM);

        return [(int) $row[0], $row[1], $row[2]];
    }

    private function count(string $table): int
    {
        return (int) $this->database->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }
}
