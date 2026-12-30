<?php

declare(strict_types=1);

use PSN100\Cron\CodeChangeWatcher;
use PSN100\Cron\ThirtyMinuteCronJobApplication;
use PSN100\DatabaseConnectionLoss;
use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnConnectionException;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/ScanTestCase.php';

final class ThirtyMinuteCronJobTest extends ScanTestCase
{
    public function testANewPlayerIsAddedWithTheirGames(): void
    {
        $player = $this->sony->addPlayer(self::ACCOUNT_ID, self::ONLINE_ID);
        $player->aboutMe = 'I hunt.';
        $player->hasPlus = true;
        $title = $this->sony->addTitle(self::GAME, ['default' => ['platinum', 'gold', 'bronze', 'bronze']]);
        $player->play($title, '2026-03-02T10:00:00Z', [1 => '2026-03-01T09:00:00Z', 2 => '2026-03-02T10:00:00Z', 3 => 5]);

        $this->scan();

        $this->assertSame(
            ['Hunter', 'se', 1, 'I hunt.', PlayerStatus::NORMAL->value, 1, 0, 1, 0, 2, 2],
            $this->player(
                'online_id, country, plus, about_me, status, bronze, silver, gold, platinum,
                trophy_count_npwr, trophy_count_sony'
            )
        );
        $this->assertTrue(in_array('avatar/' . $this->player('avatar_url')[0], $this->images->files(), true));
        $this->assertSame(
            [
                1 => ['2026-03-01 09:00:00', null, 1],
                2 => ['2026-03-02 10:00:00', null, 1],
                3 => [null, 5, 0],
            ],
            $this->fixture->fetchTrophies(self::GAME, self::ACCOUNT_ID)
        );
        $this->assertSame(
            [1, 0, 1, 0, 87, '2026-03-02 10:00:00', '2026-03-01 09:00:00', '2026-03-02 10:00:00'],
            $this->fixture->fetchTitlePlayer(self::GAME, self::ACCOUNT_ID)
        );
        $this->assertSame([[], []], [$this->queue(), $this->takeWaits()]);
        $this->assertSame(
            [
                '1 login', '1 name Hunter', '1 profile 7', '1 name Hunter', '1 summary 7', '1 list 7',
                '2 login',
                '1 title NPWR10000_00', '1 title trophies NPWR10000_00',
                '2 title NPWR10000_00', '2 title trophies NPWR10000_00',
                '1 trophies 7 NPWR10000_00',
            ],
            $this->sony->takeRequests()
        );
    }

    public function testAPlayerWhoHasNotPlayedCostsThreeRequests(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->fixture->execute('UPDATE player SET last_updated_date = NOW() - INTERVAL 1 DAY');

        $this->scan();

        $this->assertSame(['1 profile 7', '1 summary 7', '1 list 7'], $this->sony->takeRequests());
        $this->assertSame([[], []], [$this->queue(), $this->takeWaits()]);
        $this->assertSame([1], $this->player('last_updated_date > NOW() - INTERVAL 1 MINUTE'));
    }

    public function testCheatersAreOnlyChecked(): void
    {
        $player = $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->fixture->execute('UPDATE player SET status = 1, last_updated_date = NOW() - INTERVAL 1 DAY');
        $player->onlineId = 'NewName';
        $player->play($this->sony->addTitle('NPWR20000_00'), '2026-04-01T10:00:00Z', ['2026-04-01T10:00:00Z']);

        $this->scan();

        $this->assertSame(['1 profile 7', '1 summary 7'], $this->sony->takeRequests());
        $this->assertSame([], $this->queue());
        $this->assertSame(
            ['Hunter', PlayerStatus::FLAGGED->value, 1, 1],
            $this->player('online_id, status, bronze, last_updated_date > NOW() - INTERVAL 1 MINUTE')
        );
        $this->assertSame(null, $this->fixture->fetchTitlePlayer('NPWR20000_00', self::ACCOUNT_ID));
    }

    public function testACheaterIsFlaggedByTheScanThatFindsTheTrophy(): void
    {
        $this->addPlayerWithGame();
        $this->database->exec(
            "INSERT INTO cheat_rule (id, rule_type, mode, np_communication_id, label, order_id, note)
            VALUES (1, 'unobtainable', 'auto', 'NPWR10000_00', 'Can not be earned', 0, '')"
        );

        $this->scan();

        $this->assertSame([[], [PlayerStatus::FLAGGED->value]], [$this->queue(), $this->player('status')]);
        $this->assertSame([[7, 1]], $this->rows('SELECT account_id, rule_id FROM player_cheat_finding'));
    }

    public function testWaitsWhenThereIsNobodyToScan(): void
    {
        $this->database->exec("UPDATE setting SET scanning = 'Hunter' WHERE id = 1");

        $this->job->scanNextPlayer();

        $this->assertSame([5], $this->takeWaits());
        $this->assertSame(['1', 'No player to scan. Waiting 5 seconds before retrying.'], $this->worker());
    }

    public function testAPlayerWhomAnotherWorkerTakesFirstIsLeftToThem(): void
    {
        $this->addPlayerWithGame();
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('UPDATE setting SET scanning', fn (): PDOStatement => $this->fixture->execute(
            "UPDATE setting SET scanning = 'Hunter' WHERE id = 2"
        ));
        $this->job = $this->createJob($connection);

        $this->scan();

        $this->assertSame(['1 login'], $this->sony->takeRequests());
        $this->assertSame([], $this->takeWaits());
        $this->assertSame([['Hunter'], ['1', null]], [$this->queue(), $this->worker()]);
    }

    public function testAnOutageIsWaitedOutAndNothingIsLogged(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->sony->fail('1 list 7', new PsnConnectionException('Connection refused'));

        $this->scan();

        // The client itself waits 2 and 5 seconds.
        $this->assertSame([2, 5, 60], $this->takeWaits());
        $this->assertSame(
            ['Hunter', 'Encountered a problem while scanning. Waiting 1 minute before retrying.'],
            $this->worker()
        );
        $this->assertSame([['Hunter'], []], [$this->queue(), $this->log()]);
        $this->sony->takeRequests();

        $this->job->scanNextPlayer();

        // The login may have been the reason.
        $this->assertSame(['1 login', '1 profile 7', '1 summary 7', '1 list 7'], $this->sony->takeRequests());
        $this->assertSame([], $this->queue());
    }

    public function testAnUnexpectedFailureIsLoggedAndWaitedOut(): void
    {
        $this->addPlayerWithGame();
        $this->sony->answer('1 summary 7', static fn () => throw new LogicException('Something is broken.'));

        $this->scan();

        $this->assertSame([60], $this->takeWaits());
        $this->assertSame(['Hunter'], $this->queue());
        $this->assertCount(1, $this->log());
        $this->assertSame(
            1,
            preg_match(
                '/^The scan of Hunter failed and starts over: LogicException in ThirtyMinuteCronJobTest\.php:\d+: '
                . 'Something is broken\.$/D',
                $this->log()[0]
            )
        );

        $this->job->scanNextPlayer();

        $this->assertSame([], $this->queue());
    }

    public function testALockConflictIsOverSoon(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $this->job = $this->createJob($connection);
        $this->sony->answer('1 profile 7', function (): null {
            $this->database->beginTransaction();
            $this->database->exec('UPDATE player SET plus = 1');

            return null;
        });

        $this->scan();
        $this->database->rollBack();

        $this->assertSame([5], $this->takeWaits());
        $this->assertSame([['Hunter'], []], [$this->queue(), $this->log()]);
        $this->assertSame(
            'Encountered a problem while scanning. Waiting 5 seconds before retrying.',
            $this->worker()[1]
        );
    }

    public function testALostDatabaseConnectionIsLeftToTheCaller(): void
    {
        $this->addPlayerWithGame();
        $connection = MysqlTestDatabase::openSecondConnection();
        $connectionId = $connection->query('SELECT CONNECTION_ID()')->fetchColumn();
        $this->job = $this->createJob($connection);
        $this->sony->answer('1 profile 7', function () use ($connectionId): null {
            $this->database->exec("KILL {$connectionId}");

            return null;
        });

        try {
            $this->scan();
        } catch (PDOException $exception) {
            $this->assertTrue(DatabaseConnectionLoss::isCause($exception));
            $this->assertSame([[], ['Hunter']], [$this->takeWaits(), $this->queue()]);

            return;
        }

        $this->fail('Expected the lost connection to be reported.');
    }

    public function testTheWorkerStopsBetweenTwoPlayersAfterAnUpload(): void
    {
        $this->addPlayerWithGame();
        $this->sony->addPlayer('8', 'Trader');
        $this->enqueue('Hunter');
        $this->enqueue('Trader');
        $file = $this->images->path . 'upload.txt';
        file_put_contents($file, 'old');
        $this->sony->answer('1 profile 7', static function () use ($file): null {
            file_put_contents($file, 'uploaded');

            return null;
        });

        $this->createJob($this->database, new CodeChangeWatcher([$file], 0, 0))->run();
        unlink($file);

        $this->assertSame(['Trader'], $this->queue());
        $this->assertSame(['1', null], $this->worker());
    }

    public function testTheWorkerNumberIsCheckedBeforeAnythingElse(): void
    {
        $application = ThirtyMinuteCronJobApplication::fromGlobals(
            __DIR__ . '/../wwwroot',
            ['30th_minute.php', 'worker=0']
        );

        try {
            $application->run();
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Worker ID must be greater than zero. Received: 0', $exception->getMessage());

            return;
        }

        $this->fail('Expected worker 0 to be refused.');
    }
}
