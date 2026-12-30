<?php

declare(strict_types=1);

use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/ScanTestCase.php';

final class PlayerScanPrivacyServiceTest extends ScanTestCase
{
    private const string FIRST_DAY = '2026-01-10 12:00:00';

    private FakeSonyPlayer $player;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->addPlayerWithGame();
        $this->setTime(self::FIRST_DAY);
        $this->scanAndForget();
    }

    public function testAPlayerWhoHidesTheirTrophiesIsMarkedAsPrivateAtTheSecondAttempt(): void
    {
        $this->player->isPrivate = true;

        $this->scan();

        $this->assertSame([60], $this->takeWaits());
        $this->assertSame(
            ['Hunter', 'Unable to read the trophies of the player. Waiting 1 minute before retrying.'],
            $this->worker()
        );
        $this->assertSame([['Hunter'], [PlayerStatus::NORMAL->value, null]], [$this->queue(), $this->state()]);
        $this->assertSame(['1 profile 7', '1 summary 7'], $this->sony->takeRequests());

        $this->job->scanNextPlayer();

        // With a new login, because the first one may have been the reason.
        $this->assertSame(['1 login', '1 profile 7', '1 summary 7'], $this->sony->takeRequests());
        $this->assertSame([[], ['1', null], []], [$this->queue(), $this->worker(), $this->log()]);
        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, self::FIRST_DAY], $this->state());
    }

    public function testASingleRefusalDoesNotMakeThePlayerPrivate(): void
    {
        $this->sony->answer('1 summary 7', new PsnHttpResponse(403, [], '{}'));

        $this->scan();
        $this->job->scanNextPlayer();

        $this->assertSame([[], [PlayerStatus::NORMAL->value, null]], [$this->queue(), $this->state()]);
    }

    public function testAnOutageDoesNotMakeThePlayerPrivate(): void
    {
        $failures = [
            new PsnConnectionException('Operation timed out', true),
            new PsnHttpResponse(401, [], '{}'),
            new PsnHttpResponse(503, [], ''),
        ];

        foreach ($failures as $failure) {
            $this->sony->fail('1 summary 7', $failure, times: 4);
            $this->enqueue(self::ONLINE_ID);

            foreach (range(1, 4) as $attempt) {
                $this->job->scanNextPlayer();

                $this->assertSame(60, array_last($this->takeWaits()));
                $this->assertSame([['Hunter'], [PlayerStatus::NORMAL->value, null]], [$this->queue(), $this->state()]);
            }

            $this->tearDown();
            $this->setUp();
        }
    }

    public function testCheatersStayFlagged(): void
    {
        $this->database->exec('UPDATE player SET status = 1');
        $this->player->isPrivate = true;

        $this->scanTwice();

        $this->assertSame([[], [PlayerStatus::FLAGGED->value, self::FIRST_DAY]], [$this->queue(), $this->state()]);

        $this->player->isPrivate = false;
        $this->sony->removePlayer(self::ACCOUNT_ID);
        $this->setTime('2026-02-11 12:00:00');
        $this->scan();

        $this->assertSame([[], [PlayerStatus::FLAGGED->value, self::FIRST_DAY]], [$this->queue(), $this->state()]);
    }

    public function testAPlayerIsDeletedAfterThreeMonths(): void
    {
        $this->player->isPrivate = true;

        foreach ([self::FIRST_DAY, '2026-02-10 12:00:01', '2026-04-10 11:59:59'] as $time) {
            $this->setTime($time);
            $this->scanTwice();
            $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, self::FIRST_DAY], $this->state());
        }

        $this->setTime('2026-04-10 12:00:00');
        $this->scanTwice();

        $this->assertSame([[], null], [$this->queue(), $this->state()]);
        $this->assertSame([], $this->fixture->fetchTrophies(self::GAME, self::ACCOUNT_ID));
    }

    public function testAMissingPlayerIsDeletedAfterThreeMonths(): void
    {
        $this->sony->removePlayer(self::ACCOUNT_ID);

        foreach ([self::FIRST_DAY, '2026-04-10 11:59:59'] as $time) {
            $this->setTime($time);
            $this->scan();
            $this->assertSame([PlayerStatus::UNAVAILABLE->value, self::FIRST_DAY], $this->state());
        }

        $this->setTime('2026-04-10 12:00:00');
        $this->scan();

        $this->assertSame(null, $this->state());
        $this->assertSame([], $this->fixture->fetchTrophies(self::GAME, self::ACCOUNT_ID));
    }

    public function testWhatIsKnownAboutACheaterIsKept(): void
    {
        $this->database->exec('UPDATE player SET status = 1');
        $this->fixture->execute('INSERT INTO player_cheat_manual_flag (account_id) VALUES (?)', [self::ACCOUNT_ID]);
        $this->player->isPrivate = true;
        $this->scanTwice();

        $this->setTime('2026-04-11 12:00:00');
        $this->scanTwice();

        $this->assertSame(null, $this->state());
        $this->assertSame([[7]], $this->rows('SELECT account_id FROM player_cheat_manual_flag'));
    }

    public function testThePeriodGoesOnWhenAPrivatePlayerGoesMissingOrTheOtherWayRound(): void
    {
        $this->player->isPrivate = true;
        $this->scanTwice();
        $this->sony->removePlayer(self::ACCOUNT_ID);
        $this->setTime('2026-02-10 12:00:00');

        $this->scan();

        // Private players who go missing stay private, so their trophies stay hidden.
        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, self::FIRST_DAY], $this->state());

        $this->database->exec('UPDATE player SET status = ' . PlayerStatus::UNAVAILABLE->value);
        $this->sony->addPlayer(self::ACCOUNT_ID, self::ONLINE_ID)->isPrivate = true;
        $this->scanTwice();

        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, self::FIRST_DAY], $this->state());
    }

    public function testThePeriodStartsAgainAfterTheTrophiesHaveBeenShown(): void
    {
        $this->player->isPrivate = true;
        $this->scanTwice();

        // The rest of that scan fails, so the player is still marked as private.
        $this->player->isPrivate = false;
        $this->sony->fail('1 list 7', new PsnConnectionException('Connection refused'));
        $this->scan();
        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, null], $this->state());

        $this->player->isPrivate = true;
        $this->setTime('2026-05-10 12:00:00');
        $this->scanTwice();

        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, '2026-05-10 12:00:00'], $this->state());
    }

    public function testADeletionThatFailsIsLoggedAndTriedAgainTheNextTime(): void
    {
        $this->player->isPrivate = true;
        $this->scanTwice();
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec("SET SESSION innodb_lock_wait_timeout = 1, timestamp = UNIX_TIMESTAMP('2026-05-10 12:00:00')");
        $this->job = $this->createJob($connection);
        $connection->exec("INSERT INTO player_queue (online_id, ip_address) VALUES ('Hunter', '')");
        $this->database->beginTransaction();
        $this->database->exec('UPDATE trophy_earned SET progress = 1');

        $this->job->scanNextPlayer();
        $this->job->scanNextPlayer();
        $this->database->rollBack();

        $this->assertSame([PlayerStatus::PRIVATE_PROFILE->value, self::FIRST_DAY], $this->state());
        $this->assertCount(1, $this->log());
        $this->assertStringContainsString('Could not delete private or missing player (7): SQLSTATE', $this->log()[0]);

        $this->scanTwice();

        $this->assertSame(null, $this->state());
    }

    /**
     * The first failure is not believed.
     */
    private function scanTwice(): void
    {
        $this->scan();
        $this->job->scanNextPlayer();
    }

    /**
     * @return list<int|string|null>|null the status, and since when the player can't be read
     */
    private function state(): ?array
    {
        return $this->player('status, private_since');
    }
}
