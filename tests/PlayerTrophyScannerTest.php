<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/ScanTestCase.php';

final class PlayerTrophyScannerTest extends ScanTestCase
{
    private const string SECOND_GAME = 'NPWR20000_00';
    private const string THIRD_GAME = 'NPWR30000_00';

    private FakeSonyPlayer $player;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->player = $this->addPlayerWithGame();
        $this->sony->addTitle(self::SECOND_GAME);
        $this->sony->addTitle(self::THIRD_GAME);
    }

    public function testOnlyChangedGamesAreReadAndTheOldestFirst(): void
    {
        $this->scanAndForget();
        $this->play(self::SECOND_GAME, '2026-03-03T10:00:00Z');
        $this->play(self::THIRD_GAME, '2026-03-02T10:00:00Z');

        $this->scan();

        $this->assertSame(
            [
                '1 trophies 7 NPWR30000_00',
                '1 title NPWR30000_00', '1 title trophies NPWR30000_00',
                '2 title NPWR30000_00', '2 title trophies NPWR30000_00',
                '1 trophies 7 NPWR20000_00',
                '1 title NPWR20000_00', '1 title trophies NPWR20000_00',
                '2 title NPWR20000_00', '2 title trophies NPWR20000_00',
            ],
            array_slice($this->sony->takeRequests(), 3)
        );
        $this->assertSame([self::GAME, self::THIRD_GAME, self::SECOND_GAME], $this->games('last_updated_date'));

        $this->play(self::GAME, '2026-03-04T10:00:00Z', [1 => '2026-03-04T10:00:00Z']);
        $this->scan();

        $this->assertSame('1 trophies 7 NPWR10000_00', array_last($this->sony->takeRequests()));
        $this->assertSame([3, 1], $this->player('bronze, gold'));
    }

    public function testAScanThatStartsOverGoesOnWithTheGamesThatAreLeft(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->play(self::THIRD_GAME, '2026-03-03T10:00:00Z');
        $this->sony->fail('1 trophies 7 NPWR20000_00', new PsnConnectionException('Connection refused'));

        $this->scan();

        $this->assertSame([['Hunter'], [self::GAME]], [$this->queue(), $this->games()]);
        $this->sony->takeRequests();

        $this->job->scanNextPlayer();

        $this->assertFalse(in_array('1 trophies 7 NPWR10000_00', $this->sony->takeRequests(), true));
        $this->assertSame([[], [self::GAME, self::SECOND_GAME, self::THIRD_GAME]], [$this->queue(), $this->games()]);
    }

    public function testTheWorkerPageShowsHowFarTheScanHasCome(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $progress = [];
        $this->sony->answer('1 trophies 7 NPWR20000_00', function () use (&$progress): null {
            $progress = $this->rows('SELECT scanning, scan_progress FROM setting WHERE id = 1')[0];

            return null;
        });

        $this->scan();

        $this->assertSame('Hunter', $progress[0]);
        $this->assertSame(
            ['title' => 'Game NPWR20000_00', 'total' => 2, 'current' => 2, 'npCommunicationId' => 'NPWR20000_00'],
            json_decode($progress[1], true)
        );
    }

    public function testATitleIsOnlyComparedWithSonyOnceADay(): void
    {
        $this->setTime('2026-03-05 12:00:00');
        $this->scanAndForget();
        $this->sony->addPlayer('8', 'Friend')
            ->play($this->sony->title(self::GAME), '2026-03-04T10:00:00Z', [1 => '2026-03-04T09:00:00Z']);

        $this->scan('Friend');

        $this->assertSame([], $this->takeTitleRequests());
        $this->assertSame([0, 1], $this->player('bronze, gold', '8'));

        foreach (['2026-03-06 11:59:59' => 0, '2026-03-06 12:00:00' => 4, '2026-03-06 12:00:01' => 0] as $time => $count) {
            $this->setTime($time);
            $this->play(self::GAME, str_replace(' ', 'T', $time) . 'Z');
            $this->scan();

            $this->assertCount($count, $this->takeTitleRequests(), $time);
        }
    }

    public function testATitleWithSomethingNewIsComparedAtOnce(): void
    {
        $this->scanAndForget();
        $title = $this->sony->title(self::GAME);

        // The version is in the player's list.
        $title->setVersion('01.01');
        $this->play(self::GAME, '2026-03-04T10:00:00Z');
        $this->scan();

        $this->assertCount(4, $this->takeTitleRequests());
        $this->assertSame([['01.01']], $this->rows('SELECT set_version FROM trophy_title'));

        $newTrophy = count($title->trophies['trophies']);
        $title->addGroup('001', ['silver']);
        $this->play(self::GAME, '2026-03-05T10:00:00Z', [$newTrophy => '2026-03-05T10:00:00Z']);
        $this->scan();

        $this->assertCount(4, $this->takeTitleRequests());
        $this->assertSame([1], $this->player('silver'));
        $this->assertSame([], $this->queue());
    }

    public function testATitleThatCanNotBeComparedOnlyStopsThoseWithSomethingNew(): void
    {
        $this->scanAndForget();
        $this->database->exec('UPDATE trophy_title SET verified_at = NULL');
        $this->play(self::GAME, '2026-03-04T10:00:00Z', [1 => '2026-03-04T10:00:00Z']);
        $this->sony->fail('2 title NPWR10000_00', new PsnHttpResponse(503, [], ''));

        $this->scan();

        $this->assertSame([[], []], [$this->queue(), $this->log()]);
        $this->assertSame([1, 1], $this->player('bronze, gold'));
        $this->assertSame([[null]], $this->rows('SELECT verified_at FROM trophy_title'));
    }

    public function testACatalogThatCanNotBeVerifiedStopsTheScan(): void
    {
        $different = new PsnTitleFixture(self::GAME);
        foreach (range(1, 3) as $attempt) {
            $this->sony->answer('2 title trophies NPWR10000_00', FakePsnHttpTransport::json($different->trophies));
        }

        $this->scan();

        $this->assertSame(60, array_last($this->takeWaits()));
        $this->assertSame(
            ['Hunter', 'Trophy catalog verification failed. Waiting 1 minute before retrying.'],
            $this->worker()
        );
        $this->assertSame([['Hunter'], []], [$this->queue(), $this->games()]);
        $this->assertSame([], $this->rows('SELECT name FROM trophy_title'));

        $this->job->scanNextPlayer();

        $this->assertSame([[], [self::GAME]], [$this->queue(), $this->games()]);
    }

    public function testAMissingDateIsAskedForAgainAndThenThePlayerIsPostponed(): void
    {
        $this->scanAndForget();
        $this->database->exec("UPDATE player SET last_updated_date = '2026-03-01 12:00:00'");
        $this->play(self::SECOND_GAME, '');

        $this->scan();

        $this->assertSame([2, 60], $this->takeWaits());
        $this->assertSame([['Hunter'], []], [$this->queue(), $this->log()]);
        $this->assertStringContainsString('Encountered an invalid response', (string) $this->worker()[1]);

        $this->job->scanNextPlayer();

        $this->assertSame([[2], []], [$this->takeWaits(), $this->queue()]);
        $this->assertSame(['2026-03-01 13:00:00'], $this->player('last_updated_date'));
        $this->assertSame(
            ['Failed to scan Hunter because trophy title NPWR20000_00 still has an invalid last updated date after retrying.'],
            $this->log()
        );
        $this->assertSame([self::GAME], $this->games());
    }

    public function testADateThatIsThereTheSecondTimeIsUsed(): void
    {
        $this->sony->answer('1 list 7', FakePsnHttpTransport::json([
            'trophyTitles' => [['npCommunicationId' => self::GAME, 'npServiceName' => 'trophy']],
            'totalItemCount' => 1,
        ]));

        $this->scan();

        $this->assertSame([[2], []], [$this->takeWaits(), $this->queue()]);
        $this->assertSame('2026-03-01 10:00:00', $this->fixture->fetchTitlePlayer(self::GAME, self::ACCOUNT_ID)[5]);
    }

    public function testAGameThatThePlayerHasHiddenIsDeletedOnceItIsMissingFromFourAnswers(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->scanAndForget();
        $this->player->hide(self::SECOND_GAME);

        $this->scan();

        // One of the answers is read by the other worker.
        $this->assertSame(
            ['1 profile 7', '1 summary 7', '1 list 7', '1 list 7', '2 list 7', '1 list 7'],
            array_slice($this->sony->takeRequests(), 0, 6)
        );
        $this->assertSame([15, 15, 15], array_slice($this->takeWaits(), 0, 3));
        $this->assertSame([self::GAME], $this->games());
        $this->assertSame([], $this->fixture->fetchTrophies(self::SECOND_GAME, self::ACCOUNT_ID));
        $this->assertSame([1], $this->player('bronze'));
    }

    public function testAGameThatIsListedAgainIsKept(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->scanAndForget();
        $this->player->hide(self::SECOND_GAME);
        $this->sony->answer('2 list 7', function (): null {
            $this->player->show(self::SECOND_GAME);

            return null;
        });

        $this->scan();

        $this->assertSame([[15, 15], []], [$this->takeWaits(), $this->queue()]);
        $this->assertSame([self::GAME, self::SECOND_GAME], $this->games());
    }

    public function testNothingIsDeletedWhenTheListCanNotBeReadAgain(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->scanAndForget();
        $this->player->hide(self::SECOND_GAME);
        $timeout = new PsnConnectionException('Operation timed out', true);
        $this->sony->answer('1 list 7', null, $timeout);

        $this->scan();

        $this->assertSame([[15, 60], ['Hunter']], [$this->takeWaits(), $this->queue()]);
        $this->assertSame([self::GAME, self::SECOND_GAME], $this->games());
    }

    public function testAnEmptyListIsNotBelieved(): void
    {
        $this->scanAndForget();
        $this->player->hide(self::GAME);

        $this->scan();

        $this->assertSame([[60], ['Hunter']], [$this->takeWaits(), $this->queue()]);
        $this->assertSame('No trophy titles returned. Waiting 1 minute before retrying.', $this->worker()[1]);

        $this->job->scanNextPlayer();

        $this->assertSame([[], []], [$this->takeWaits(), $this->queue()]);
        $this->assertSame([self::GAME], $this->games());
        $this->assertSame(
            ['Skipped deleting missing games for Hunter (7) because no trophy titles were returned.'],
            $this->log()
        );
    }

    public function testAnEmptyListDuringTheCheckIsNotBelievedEither(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->scanAndForget();
        $this->player->hide(self::SECOND_GAME);
        $this->sony->answer(
            '2 list 7',
            FakePsnHttpTransport::json(['trophyTitles' => [], 'totalItemCount' => 0])
        );

        $this->scan();

        $this->assertSame([[15, 15, 60], ['Hunter']], [$this->takeWaits(), $this->queue()]);
        $this->assertSame([self::GAME, self::SECOND_GAME], $this->games());

        $this->job->scanNextPlayer();

        $this->assertSame([[self::GAME], []], [$this->games(), $this->log()]);
    }

    public function testManyMissingGamesHaveToBeMissingInTwoScans(): void
    {
        $this->scanAndForget();
        foreach (range(1, 50) as $number) {
            $game = sprintf('NPWR9%04d_00', $number);
            $this->fixture->addTitle($game, ['default' => ['bronze']]);
            $this->fixture->earn($game, self::ACCOUNT_ID, [0 => '2026-01-01 00:00:00']);
            $this->fixture->execute(
                "INSERT INTO trophy_title_player (
                    np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date
                ) VALUES (?, ?, 1, 0, 0, 0, 100, '2026-01-01 00:00:00')",
                [$game, self::ACCOUNT_ID]
            );
        }

        $this->scan();

        $this->assertSame([[60], ['Hunter']], [$this->takeWaits(), $this->queue()]);
        $this->assertSame(
            'Trophy title count lower than expected. Waiting 1 minute before retrying.',
            $this->worker()[1]
        );
        $this->assertCount(51, $this->games());

        $this->job->scanNextPlayer();

        $this->assertSame([[15, 15, 15], []], [$this->takeWaits(), $this->queue()]);
        $this->assertSame([self::GAME], $this->games());
        $this->assertSame([[1]], $this->rows('SELECT COUNT(*) FROM trophy_earned'));
    }

    public function testANumberOfTrophiesThatDiffersIsCheckedOnce(): void
    {
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->player->hide(self::SECOND_GAME);

        $this->scan();

        $this->assertSame([[], ['Hunter']], [$this->takeWaits(), $this->queue()]);
        $this->sony->takeRequests();

        $this->job->scanNextPlayer();

        $this->assertSame([[], [1, 2]], [$this->queue(), $this->player('trophy_count_npwr, trophy_count_sony')]);
        $this->assertSame(['1 profile 7', '1 summary 7', '1 list 7'], $this->sony->takeRequests());

        // The hidden game still makes the same difference, so there is nothing to check.
        $this->play(self::THIRD_GAME, '2026-03-03T10:00:00Z');
        $this->scan();

        $this->assertSame([[], [2, 3]], [$this->queue(), $this->player('trophy_count_npwr, trophy_count_sony')]);
    }

    public function testATrophyThatIsEarnedDuringTheScanIsFoundInTheSameTurn(): void
    {
        $this->scanAndForget();
        $this->sony->answer('1 list 7', function (): null {
            $this->play(self::GAME, '2026-03-04T10:00:00Z', [1 => '2026-03-04T10:00:00Z']);

            return null;
        });

        $this->scan();
        $this->job->scanNextPlayer();

        $this->assertSame([[], []], [$this->queue(), $this->takeWaits()]);
        $this->assertSame([1, 1, 2, 2], $this->player('bronze, gold, trophy_count_npwr, trophy_count_sony'));
    }

    public function testAPlayerWithoutTrophiesIsNotAskedForTheirGames(): void
    {
        $this->sony->addPlayer('8', 'Trader');

        $this->scan('Trader');

        $this->assertSame('1 summary 8', array_last($this->sony->takeRequests()));
        $this->assertSame([[], [99, 0]], [$this->queue(), $this->player('status, bronze', '8')]);
    }

    public function testAListWithSeveralPagesIsReadToTheEnd(): void
    {
        $second = FakePsnHttpTransport::json([
            'trophyTitles' => [[
                'npCommunicationId' => self::SECOND_GAME,
                'npServiceName' => 'trophy',
                'lastUpdatedDateTime' => '2026-03-02T10:00:00Z',
            ]],
            'totalItemCount' => 801,
        ]);
        $first = FakePsnHttpTransport::json([
            'trophyTitles' => [[
                'npCommunicationId' => self::GAME,
                'npServiceName' => 'trophy',
                'lastUpdatedDateTime' => '2026-03-01T10:00:00Z',
            ]],
            'totalItemCount' => 801,
            'nextOffset' => 800,
        ]);
        $this->play(self::SECOND_GAME, '2026-03-02T10:00:00Z');
        $this->sony->answer('1 list 7', $first, $second);

        $this->scan();

        $this->assertSame([[], [self::GAME, self::SECOND_GAME]], [$this->queue(), $this->games()]);
    }

    public function testATitleThatSonyRefusesIsNotLogged(): void
    {
        $this->sony->fail('1 title NPWR10000_00', new PsnHttpResponse(503, [], ''));

        $this->scan();

        $this->assertSame([['Hunter'], []], [$this->queue(), $this->log()]);
    }

    /**
     * @param array<int, string|int> $trophies see FakeSonyPlayer::play()
     */
    private function play(string $game, string $date, array $trophies = ['2026-03-01T09:00:00Z']): void
    {
        $this->player->play($this->sony->title($game), $date, $trophies);
    }

    /**
     * @return list<string> the requests about titles, and not about the players' progress in them
     */
    private function takeTitleRequests(): array
    {
        return array_values(array_filter(
            $this->sony->takeRequests(),
            static fn (string $request): bool => str_contains($request, ' title ')
        ));
    }

    /**
     * @return list<string>
     */
    private function games(string $order = 'np_communication_id'): array
    {
        return array_column($this->rows("SELECT np_communication_id FROM trophy_title_player ORDER BY {$order}"), 0);
    }
}
