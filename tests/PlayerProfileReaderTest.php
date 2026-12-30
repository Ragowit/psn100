<?php

declare(strict_types=1);

use PSN100\PlayerStatus;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/ScanTestCase.php';

final class PlayerProfileReaderTest extends ScanTestCase
{
    public function testAnUnknownNameIsAskedForTwiceAndThenRemovedFromTheQueue(): void
    {
        $this->scan('Nobody');

        $this->assertSame(['1 login', '1 name Nobody', '1 name Nobody'], $this->sony->takeRequests());
        $this->assertSame([5], $this->takeWaits());
        $this->assertSame([[], [], ['1', null]], [$this->queue(), $this->log(), $this->worker()]);
        $this->assertSame([], $this->rows('SELECT online_id FROM player'));
    }

    public function testAnOldNameFindsThePlayer(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->sony->removePlayer(self::ACCOUNT_ID);
        $player = $this->sony->addPlayer('8', 'FirstName');
        $player->onlineId = 'SecondName';

        $this->scan('FirstName');

        $this->assertSame([[], ['SecondName']], [$this->queue(), $this->player('online_id', '8')]);
        $this->assertSame(['Hunter'], $this->player('online_id'));
    }

    public function testAPlayerWhomSonyNoLongerHasIsMarkedAsMissing(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->sony->removePlayer(self::ACCOUNT_ID);

        $this->scan();

        $this->assertSame(['1 profile 7', '1 profile 7'], $this->sony->takeRequests());
        $this->assertSame(
            [PlayerStatus::UNAVAILABLE->value, 1],
            $this->player('status, private_since > NOW() - INTERVAL 1 MINUTE')
        );
        // Checked every day for months, so it must not fill the log.
        $this->assertSame([[], [], ['1', null]], [$this->queue(), $this->log(), $this->worker()]);
    }

    public function testASingleNotFoundAnswerIsNotTrusted(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $notFound = new PsnHttpResponse(404, [], '{}');

        $this->sony->answer('1 profile 7', $notFound);
        $this->scan();

        $this->assertSame([5], $this->takeWaits());
        $this->assertSame([[], [PlayerStatus::NORMAL->value, null]], [$this->queue(), $this->player('status, private_since')]);

        // The second answer says nothing about the player either.
        $this->sony->answer('1 profile 7', $notFound, new PsnConnectionException('Operation timed out', true));
        $this->scan();

        $this->assertSame([5, 60], $this->takeWaits());
        $this->assertSame(
            [['Hunter'], [PlayerStatus::NORMAL->value, null]],
            [$this->queue(), $this->player('status, private_since')]
        );
    }

    public function testAPlayerWhoseAnswersCanNotBeUsedIsTriedTwiceAndThenPostponed(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $answers = [
            new PsnHttpResponse(500, [], '{}'),
            new PsnHttpResponse(200, [], 'no JSON'),
            // An opt-out is written in the text, so the profile can't be used without it.
            FakePsnHttpTransport::json(['onlineId' => 'Hunter', 'isPlus' => false]),
        ];

        foreach ($answers as $answer) {
            $this->fixture->execute("UPDATE player SET last_updated_date = '2026-01-01 00:00:00'");
            $this->enqueue(self::ONLINE_ID);
            $this->sony->fail('1 profile 7', $answer, times: 2);

            $this->job->scanNextPlayer();

            $this->assertSame(60, array_last($this->takeWaits()));
            $this->assertSame(
                [
                    'Hunter',
                    'Encountered an invalid response from the PlayStation API while scanning Hunter. '
                    . 'Waiting 1 minute before retrying.',
                ],
                $this->worker()
            );
            $this->assertSame([['Hunter'], ['2026-01-01 00:00:00']], [$this->queue(), $this->player('last_updated_date')]);

            $this->job->scanNextPlayer();

            $this->assertSame([[], ['1', null]], [$this->queue(), $this->worker()]);
            $this->assertSame(
                [PlayerStatus::NORMAL->value, '2026-01-01 01:00:00'],
                $this->player('status, last_updated_date')
            );
            $this->assertSame([], $this->log());
        }
    }

    public function testAPlayerWhomSonyRefusesToShowHasHadTheirTurn(): void
    {
        $this->addPlayerWithGame();
        $this->scanAndForget();
        $this->fixture->execute("UPDATE player SET last_updated_date = '2026-01-01 00:00:00'");
        $this->sony->answer('1 profile 7', new PsnHttpResponse(403, [], '{}'));

        $this->scan();

        $this->assertSame([], $this->takeWaits());
        $this->assertSame([[], [], ['1', null]], [$this->queue(), $this->log(), $this->worker()]);
        $this->assertSame(
            [PlayerStatus::NORMAL->value, null, 1],
            $this->player('status, private_since, last_updated_date > NOW() - INTERVAL 1 MINUTE')
        );
    }
}
