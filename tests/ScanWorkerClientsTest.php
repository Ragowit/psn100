<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/ScanTestCase.php';

final class ScanWorkerClientsTest extends ScanTestCase
{
    public function testOneLoginLastsForManyPlayers(): void
    {
        foreach (range(1, 4) as $number) {
            $title = $this->sony->addTitle("NPWR{$number}0000_00");
            $this->sony->addPlayer((string) $number, "Player{$number}")
                ->play($title, '2026-03-01T10:00:00Z', ['2026-03-01T09:00:00Z']);

            $this->scan("Player{$number}");
        }

        $this->assertSame([], $this->queue());
        $this->assertSame(
            ['1 login', '2 login'],
            array_values(array_filter(
                $this->sony->takeRequests(),
                static fn (string $request): bool => str_ends_with($request, 'login')
            ))
        );
    }

    public function testAnOldLoginIsRenewedBeforeTheNextPlayer(): void
    {
        $this->sony->loginLifetime = 1;
        $this->addPlayerWithGame();
        $this->scanAndForget();

        $this->scan();

        $this->assertSame(['1 login', '1 profile 7', '1 summary 7', '1 list 7'], $this->sony->takeRequests());
    }

    public function testTheRefreshTokenOfEveryLoginIsSaved(): void
    {
        $this->sony->answer('1 login', FakePsnHttpTransport::json([
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1-new',
            'expires_in' => 3600,
        ]));
        $this->addPlayerWithGame();

        $this->scan();

        $this->assertSame([['refresh-1-new'], ['refresh-2']], $this->rows('SELECT refresh_token FROM setting ORDER BY id'));
    }

    public function testAnOutageIsWaitedOutBeforeAPlayerIsPicked(): void
    {
        $this->sony->addPlayer(self::ACCOUNT_ID, self::ONLINE_ID);
        $workers = [];
        $showWorker = function () use (&$workers): null {
            $workers[] = $this->worker();

            return null;
        };
        $this->sony->answer(
            '1 login',
            new PsnConnectionException('Could not resolve host'),
            new PsnHttpResponse(503, [], ''),
            FakePsnHttpTransport::json(['unexpected' => 'answer']),
            $showWorker
        );

        $this->scan();

        $this->assertSame([60, 60, 60], $this->takeWaits());
        $this->assertSame([['1', 'Encountered a login problem. Waiting 1 minute before retrying.']], $workers);
        $this->assertSame([[], []], [$this->queue(), $this->log()]);
    }

    public function testAWorkerThatSonyDoesNotLetInWaitsAndLetsOthersHaveThePlayer(): void
    {
        $this->sony->addPlayer(self::ACCOUNT_ID, self::ONLINE_ID);
        $this->database->exec("UPDATE setting SET scanning = 'Hunter' WHERE id = 1");
        $workers = [];
        $refuse = function () use (&$workers): PsnHttpResponse {
            $workers[] = $this->worker();

            return FakePsnHttpTransport::json(['error' => 'invalid_grant'], 400);
        };
        $this->sony->answer('1 login', $refuse, $refuse, new PsnHttpResponse(401, [], '{}'));

        $this->scan();

        $this->assertSame([1800, 1800, 1800], $this->takeWaits());
        $this->assertSame([['Hunter', null], ['1', null]], $workers);
        $this->assertSame(array_fill(0, 3, "Can't login with worker 1"), $this->log());
        $this->assertSame([], $this->queue());
    }

    public function testAWorkerThatIsNotInTheTableIsReported(): void
    {
        $this->database->exec('DELETE FROM setting WHERE id = 1');

        $this->scan();

        $this->assertSame([60], $this->takeWaits());
        $this->assertCount(1, $this->log());
        $this->assertStringContainsString(
            'The scan of the next player failed and starts over: RuntimeException in ScanWorkerClients.php:',
            $this->log()[0]
        );
        $this->assertStringContainsString('Worker 1 is not in the setting table.', $this->log()[0]);
    }

    public function testNothingIsAddedToTheCatalogWithoutASecondWorker(): void
    {
        $this->addPlayerWithGame();
        $this->sony->answer('2 login', new PsnHttpResponse(400, [], '{}'));

        $this->scan();

        $this->assertSame([60], $this->takeWaits());
        $this->assertSame(
            ['Hunter', 'No different verification worker is available. Waiting 1 minute before retrying.'],
            $this->worker()
        );
        $this->assertSame([['Hunter'], []], [$this->queue(), $this->rows('SELECT name FROM trophy_title')]);

        $this->job->scanNextPlayer();

        $this->assertSame([], $this->queue());
    }

    public function testTheWaitThatSonyAsksForIsShown(): void
    {
        $this->addPlayerWithGame();
        $messages = [];
        $showMessage = function () use (&$messages): null {
            $messages[] = $this->worker()[1];

            return null;
        };
        $this->sony->answer(
            '1 profile 7',
            new PsnHttpResponse(429, ['retry-after' => '800'], ''),
            $showMessage,
        );
        $this->sony->answer(
            '1 summary 7',
            new PsnHttpResponse(429, ['retry-after' => '9'], ''),
            $showMessage,
        );

        $this->scan();

        // The second one is too short for a message, so the last one is still there.
        $this->assertSame(array_fill(0, 2, 'The PlayStation API asked us to wait 800 seconds.'), $messages);
        $this->assertSame([[800, 9], []], [$this->takeWaits(), $this->queue()]);
    }
}
