<?php

declare(strict_types=1);

use PSN100\Cron\FlaggedPlayerChecker;
use PSN100\Cron\PlayerScanPrivacyService;
use PSN100\Cron\PlayerScanProfileSynchronizer;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnTrophyClient;
use Tustin\Haste\Exception\NotFoundHttpException;
use Tustin\Haste\Exception\UnauthorizedHttpException;
use Tustin\PlayStation\Client;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnClientStubs.php';
require_once __DIR__ . '/FakePsnHttpTransport.php';

final class FlaggedPlayerCheckerTest extends TestCase
{
    private const string OLD_DATE = '2020-01-01 00:00:00';
    private const string NOW = '2026-01-10 12:00:00';

    private PDO $database;
    private FlaggedPlayerChecker $checker;
    private int $lookups = 0;

    protected function setUp(): void
    {
        $this->lookups = 0;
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
        $this->check(new NotFoundHttpException('Not found'));

        $this->assertSame([1, self::NOW, self::NOW], $this->player());
        $this->assertSame(0, $this->count('player_queue'));
    }

    public function testOtherFailuresWaitForTheNextMonth(): void
    {
        $this->check(new RuntimeException('Forbidden', 403));

        $this->assertSame([1, self::NOW, null], $this->player());
    }

    public function testRetriesSoonWhenPsnCannotBeReached(): void
    {
        $this->check(new UnauthorizedHttpException('Access token expired'));

        $this->assertSame([1, self::OLD_DATE, null], $this->player());
    }

    public function testInvalidResponseIsTriedAgainAndThenPostponedToTheNextDay(): void
    {
        $this->check(new TypeError('null response'));

        $this->assertSame(2, $this->lookups);
        $this->assertSame([1, '2025-12-11 12:00:00', null], $this->player());
    }

    private function check(string|Throwable $aboutMe, ?PsnHttpResponse $trophyFailure = null): void
    {
        $user = new class ($aboutMe) {
            public function __construct(
                private readonly string|Throwable $aboutMe,
            ) {
            }

            public function accountId(): string
            {
                return '100';
            }

            public function onlineId(): string
            {
                return 'Cheater';
            }

            public function aboutMe(): string
            {
                return is_string($this->aboutMe) ? $this->aboutMe : throw $this->aboutMe;
            }
        };
        $client = new Client();
        $client->onFindUser = function () use ($user): object {
            $this->lookups++;

            return $user;
        };

        $summary = $trophyFailure ?? FakePsnHttpTransport::json([
            'trophyLevel' => 1,
            'earnedTrophies' => ['bronze' => 0, 'silver' => 0, 'gold' => 0, 'platinum' => 0],
        ]);
        // A failure is checked once more before the profile counts as private.
        $trophyClient = new PsnTrophyClient('token', new FakePsnHttpTransport([$summary, $summary]));

        $this->checker->check($client, $trophyClient, '100', 'Cheater', 1);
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
