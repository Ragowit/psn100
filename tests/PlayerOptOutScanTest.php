<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanProfileSynchronizer;
use PSN100\Cron\PlayerScanProfileSyncResult;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\PlayerStatus;
use PSN100\Psn100Logger;
use Tustin\PlayStation\Client;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/PsnClientStubs.php';

/**
 * Follows a player who opts out and in again through the scan that reads their profile.
 */
final class PlayerOptOutScanTest extends TestCase
{
    private const array ACCOUNT_TABLES = [
        'trophy_earned',
        'trophy_group_player',
        'trophy_title_player',
        'player_ranking',
        'player_report',
        'player_cheat_manual_flag',
    ];

    private PDO $database;

    /** @var list<int> */
    private array $sleptSeconds = [];

    protected function setUp(): void
    {
        $this->sleptSeconds = [];
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $this->database->exec('CREATE TABLE setting (id INTEGER PRIMARY KEY, scanning TEXT, scan_progress TEXT)');
        $this->database->exec("INSERT INTO setting (id, scanning) VALUES (1, 'Player')");
        $this->database->exec('CREATE TABLE player_queue (online_id TEXT PRIMARY KEY)');
        $this->database->exec('CREATE TABLE player_opt_out (account_id TEXT PRIMARY KEY)');
        $this->database->exec(
            'CREATE TABLE player (
                account_id TEXT PRIMARY KEY,
                online_id TEXT NOT NULL,
                country TEXT,
                avatar_url TEXT,
                plus INTEGER,
                about_me TEXT,
                status INTEGER NOT NULL DEFAULT 99,
                last_updated_date TEXT
            )'
        );

        $this->database->exec('CREATE TABLE cheat_rule (id INTEGER PRIMARY KEY, mode TEXT, is_active INTEGER)');
        $this->database->exec("INSERT INTO cheat_rule VALUES (1, 'auto', 1), (2, 'review', 1)");
        $this->database->exec('CREATE TABLE player_cheat_finding (account_id INTEGER, rule_id INTEGER)');

        foreach (self::ACCOUNT_TABLES as $table) {
            $this->database->exec("CREATE TABLE {$table} (account_id TEXT NOT NULL)");
        }
    }

    public function testOptOutDeletesThePlayerAndRemembersOnlyTheAccount(): void
    {
        $this->insertPlayer();

        $result = $this->scan('Hi! psn100 optout');

        $this->assertTrue($result->shouldSkipPlayer());
        $this->assertSame(0, $this->count('player'));
        $this->assertSame(0, $this->count('trophy_earned'));
        $this->assertSame(0, $this->count('player_queue'));
        $this->assertSame(1, $this->count('player_opt_out'));
        $this->assertSame('1', (string) $this->database->query('SELECT scanning FROM setting')->fetchColumn());
    }

    public function testNewPlayerWithOptOutIsNeverAdded(): void
    {
        $this->assertTrue($this->scan('PSN100 OPTOUT')->shouldSkipPlayer());
        $this->assertSame(0, $this->count('player'));
        $this->assertSame(1, $this->count('player_opt_out'));
    }

    public function testStaysOptedOutWithoutTheTextAndUnderAnotherName(): void
    {
        $this->insertPlayer();
        $this->scan('PSN100 OPTOUT');

        $result = $this->scan('Just a normal text', 'NewName');

        $this->assertTrue($result->shouldSkipPlayer());
        $this->assertSame(0, $this->count('player'));
        $this->assertSame(0, $this->count('player_queue'));
        $this->assertSame(1, $this->count('player_opt_out'));
    }

    public function testDeletesAnOptedOutPlayerThatCameBackFromABackup(): void
    {
        $this->database->exec("INSERT INTO player_opt_out (account_id) VALUES ('100')");
        $this->insertPlayer();

        $this->assertTrue($this->scan('')->shouldSkipPlayer());
        $this->assertSame(0, $this->count('player'));
        $this->assertSame(1, $this->count('player_opt_out'));
    }

    public function testOptInAddsThePlayerAgain(): void
    {
        $this->scan('PSN100 OPTOUT');

        $result = $this->scan('PSN100 OPTIN');

        $this->assertTrue($result->isSuccess());
        $this->assertSame(0, $this->count('player_opt_out'));
        $this->assertSame(PlayerStatus::NEW_PLAYER->value, $this->playerStatus());
    }

    public function testOptOutAndInDoesNotClearAManualCheaterFlag(): void
    {
        $this->insertPlayer();
        $this->database->exec("INSERT INTO player_cheat_manual_flag (account_id) VALUES ('100')");

        $this->scan('PSN100 OPTOUT');
        $this->assertSame(1, $this->count('player_cheat_manual_flag'));

        $this->scan('PSN100 OPTIN');
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->playerStatus());
    }

    public function testOptOutAndInDoesNotClearAFlagFromARule(): void
    {
        $this->insertPlayer();
        $this->database->exec('INSERT INTO player_cheat_finding (account_id, rule_id) VALUES (100, 1), (100, 2)');

        $this->scan('PSN100 OPTOUT');
        // The review finding never tagged anyone, so there is no reason to keep it.
        $this->assertSame(1, $this->count('player_cheat_finding'));

        // No trophies are stored now, as if the player had hidden the game.
        $this->scan('PSN100 OPTIN');
        $this->assertSame(PlayerStatus::FLAGGED->value, $this->playerStatus());
        $this->assertSame(1, $this->count('player_cheat_finding'));
    }

    public function testAFlagIsNotRestoredWhenTheRuleWasTurnedOffMeanwhile(): void
    {
        $this->database->exec('INSERT INTO player_cheat_finding (account_id, rule_id) VALUES (100, 1)');
        $this->database->exec('UPDATE cheat_rule SET is_active = 0');

        $this->scan('');

        $this->assertSame(PlayerStatus::NEW_PLAYER->value, $this->playerStatus());
    }

    public function testPlayersWithoutInstructionsAreScannedAsUsual(): void
    {
        $this->insertPlayer();

        $this->assertTrue($this->scan('Just a normal text')->isSuccess());
        $this->assertSame(1, $this->count('player'));
        $this->assertSame(1, $this->count('trophy_earned'));
        $this->assertSame(0, $this->count('player_opt_out'));
    }

    public function testKeepsThePlayerQueuedWhenTheDeletionFails(): void
    {
        $this->insertPlayer();
        $this->database->exec(
            "CREATE TRIGGER fail_delete BEFORE DELETE ON trophy_earned BEGIN SELECT RAISE(ABORT, 'locked'); END"
        );

        $this->assertTrue($this->scan('PSN100 OPTOUT')->shouldSkipPlayer());
        $this->assertSame([60], $this->sleptSeconds);
        $this->assertSame(1, $this->count('player'));
        $this->assertSame(1, $this->count('player_queue'));
        $this->assertSame(0, $this->count('player_opt_out'));
    }

    public function testAdminOptOutDuringAScanIsNotUndone(): void
    {
        $this->insertPlayer();

        $result = $this->scan('Just a normal text', whileFetchingAvatar: function (): void {
            $this->database->exec('DELETE FROM player');
            $this->database->exec("INSERT INTO player_opt_out (account_id) VALUES ('100')");
        });

        $this->assertTrue($result->shouldSkipPlayer());
        $this->assertSame(0, $this->count('player'));
        $this->assertSame(1, $this->count('player_opt_out'));
    }

    private function insertPlayer(): void
    {
        $this->database->exec("INSERT INTO player (account_id, online_id, status) VALUES ('100', 'Player', 0)");
        $this->database->exec("INSERT INTO trophy_earned (account_id) VALUES ('100')");
    }

    private function scan(
        string $aboutMe,
        string $onlineId = 'Player',
        ?Closure $whileFetchingAvatar = null,
    ): PlayerScanProfileSyncResult {
        $this->database->exec("INSERT OR IGNORE INTO player_queue (online_id) VALUES ('{$onlineId}')");

        $user = new class ($aboutMe, $onlineId, $whileFetchingAvatar) {
            public function __construct(
                private string $aboutMe,
                private string $onlineId,
                private ?Closure $whileFetchingAvatar,
            ) {
            }

            public function accountId(): string
            {
                return '100';
            }

            public function onlineId(): string
            {
                return $this->onlineId;
            }

            public function aboutMe(): string
            {
                return $this->aboutMe;
            }

            public function avatarUrls(): ?array
            {
                if ($this->whileFetchingAvatar !== null) {
                    ($this->whileFetchingAvatar)();
                }

                return null;
            }

            public function hasPlus(): bool
            {
                return false;
            }
        };

        $client = new Client();
        $client->onGet = static fn (): array => [
            'profile' => [
                'accountId' => '100',
                'onlineId' => $onlineId,
                'npId' => base64_encode($onlineId . '@b6.se'),
            ],
        ];
        $client->onFindUser = static fn (): object => $user;

        $synchronizer = new PlayerScanProfileSynchronizer(
            $this->database,
            new Psn100Logger($this->database),
            new WorkerScanCoordinator($this->database),
            sleeper: function (int $seconds): void {
                $this->sleptSeconds[] = $seconds;
            },
        );

        return $synchronizer->synchronizeProfile($client, ['online_id' => $onlineId], 1, $onlineId);
    }

    private function count(string $table): int
    {
        return (int) $this->database->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    private function playerStatus(): int
    {
        return (int) $this->database->query('SELECT status FROM player')->fetchColumn();
    }
}
