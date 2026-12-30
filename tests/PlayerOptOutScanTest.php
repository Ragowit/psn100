<?php

declare(strict_types=1);

use PSN100\PlayerStatus;

require_once __DIR__ . '/ScanTestCase.php';

/**
 * Follows a player who opts out and in again with a text in their profile.
 */
final class PlayerOptOutScanTest extends ScanTestCase
{
    private FakeSonyPlayer $player;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->addPlayerWithGame();
    }

    public function testOptOutDeletesThePlayerAndRemembersOnlyTheAccount(): void
    {
        $this->scanAndForget();

        $this->scanWithText('Hi! psn100 optout');

        $this->assertSame(['1 profile 7'], $this->sony->takeRequests());
        $this->assertSame([[], ['1', null]], [$this->queue(), $this->worker()]);
        $this->assertSame([0, 0, 0, 1], $this->countRows());
    }

    public function testANewPlayerWithTheTextIsNeverAdded(): void
    {
        $this->scanWithText('PSN100 OPTOUT');

        $this->assertSame([], $this->queue());
        $this->assertSame([0, 0, 0, 1], $this->countRows());
    }

    public function testStaysOptedOutWithoutTheTextAndUnderAnotherName(): void
    {
        $this->scanAndForget();
        $this->scanWithText('PSN100 OPTOUT');
        $this->player->onlineId = 'Collector';

        $this->scanWithText('Just a normal text', 'Collector');

        $this->assertSame([], $this->queue());
        $this->assertSame([0, 0, 0, 1], $this->countRows());
    }

    public function testDeletesAnOptedOutPlayerThatCameBackFromABackup(): void
    {
        $this->scanAndForget();
        $this->fixture->execute('INSERT INTO player_opt_out (account_id) VALUES (?)', [self::ACCOUNT_ID]);

        $this->scan();

        $this->assertSame([0, 0, 0, 1], $this->countRows());
    }

    public function testOptInAddsThePlayerAgain(): void
    {
        $this->scanWithText('PSN100 OPTOUT');

        $this->scanWithText('PSN100 OPTIN');

        $this->assertSame([], $this->queue());
        $this->assertSame([1, 1, 1, 0], $this->countRows());
        $this->assertSame([PlayerStatus::NORMAL->value], $this->player('status'));
    }

    public function testAFlagFromAnAdminComesBackWithThePlayer(): void
    {
        $this->scanAndForget();
        $this->fixture->execute('INSERT INTO player_cheat_manual_flag (account_id) VALUES (?)', [self::ACCOUNT_ID]);

        $this->scanWithText('PSN100 OPTOUT');
        $this->assertSame(1, $this->fixture->fetchValue('SELECT COUNT(*) FROM player_cheat_manual_flag'));

        $this->scanWithText('PSN100 OPTIN');
        $this->assertSame([PlayerStatus::FLAGGED->value], $this->player('status'));
    }

    public function testAFlagFromARuleComesBackWithThePlayer(): void
    {
        $this->scanAndForget();
        $this->addFindings();

        $this->scanWithText('PSN100 OPTOUT');
        // The finding that an admin should have looked at never flagged anyone, so there is no reason to keep it.
        $this->assertSame([[1]], $this->rows('SELECT rule_id FROM player_cheat_finding'));

        $this->scanWithText('PSN100 OPTIN');
        $this->assertSame([PlayerStatus::FLAGGED->value], $this->player('status'));
        $this->assertSame([[1]], $this->rows('SELECT rule_id FROM player_cheat_finding'));
    }

    public function testAFlagFromARuleThatIsNoLongerUsedDoesNotComeBack(): void
    {
        $this->addFindings();
        $this->database->exec('UPDATE cheat_rule SET is_active = 0');

        $this->scan();

        $this->assertSame([PlayerStatus::NORMAL->value], $this->player('status'));
    }

    public function testCheatersCanOptOutTooButTheFindingIsKept(): void
    {
        $this->scanAndForget();
        $this->addFindings();
        $this->database->exec('UPDATE player SET status = 1');

        $this->scanWithText('psn100 optout');

        $this->assertSame([], $this->queue());
        $this->assertSame([0, 0, 0, 1], $this->countRows());
        $this->assertSame([[1]], $this->rows('SELECT rule_id FROM player_cheat_finding'));
    }

    public function testAnOptOutByAnAdminDuringTheScanIsNotUndone(): void
    {
        $this->scanAndForget();
        $this->player->avatarUrl = 'https://image.example/another.png';
        $this->pictureServer->contents[$this->player->avatarUrl] = 'not a picture';
        $this->sony->answer('1 profile 7', function (): null {
            // The profile has been read by then, and the player is about to be saved.
            $this->pictureServer->onRequest = function (): void {
                $this->database->exec('DELETE FROM player');
                $this->fixture->execute('INSERT INTO player_opt_out (account_id) VALUES (?)', [self::ACCOUNT_ID]);
            };

            return null;
        });

        $this->scan();

        $this->assertSame(['1 profile 7'], $this->sony->takeRequests());
        $this->assertSame([0, 1], [$this->countRows()[0], $this->countRows()[3]]);
    }

    public function testThePlayerStaysInTheQueueWhenTheDeletionFails(): void
    {
        $this->scanAndForget();
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $this->job = $this->createJob($connection);
        $this->database->beginTransaction();
        $this->database->exec('UPDATE trophy_earned SET progress = 1');
        $connection->exec("INSERT INTO player_queue (online_id, ip_address) VALUES ('Hunter', '')");
        $this->player->aboutMe = 'PSN100 OPTOUT';

        $this->job->scanNextPlayer();
        $this->database->rollBack();

        $this->assertSame([['Hunter'], [1, 1, 1, 0]], [$this->queue(), $this->countRows()]);

        $this->job->scanNextPlayer();

        $this->assertSame([[], [0, 0, 0, 1]], [$this->queue(), $this->countRows()]);
    }

    private function scanWithText(string $aboutMe, string $onlineId = self::ONLINE_ID): void
    {
        $this->player->aboutMe = $aboutMe;
        $this->scan($onlineId);
    }

    /**
     * Rule 1 flags players, and rule 2 only tells the admins about them.
     */
    private function addFindings(): void
    {
        $this->database->exec(
            "INSERT INTO cheat_rule (id, rule_type, mode, np_communication_id, label, order_id, note) VALUES
                (1, 'unobtainable', 'auto', 'NPWR99999_00', 'Flags', 0, ''),
                (2, 'unobtainable', 'review', 'NPWR99999_00', 'Tells', 0, '')"
        );
        $this->database->exec(
            "INSERT INTO player_cheat_finding (account_id, rule_id, np_communication_id) VALUES
                (7, 1, 'NPWR99999_00'), (7, 2, 'NPWR99999_00')"
        );
    }

    /**
     * @return list<int> players, games, trophies and opted-out accounts
     */
    private function countRows(): array
    {
        return array_map(
            fn (string $table): int => $this->fixture->fetchValue("SELECT COUNT(*) FROM {$table}"),
            ['player', 'trophy_title_player', 'trophy_earned', 'player_opt_out']
        );
    }
}
