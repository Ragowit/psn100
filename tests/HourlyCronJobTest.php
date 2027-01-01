<?php

declare(strict_types=1);

use PSN100\Cron\HourlyCronJob;
use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;

require_once __DIR__ . '/CronJobTestCase.php';

final class HourlyCronJobTest extends CronJobTestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string POPULAR_GAME = 'NPWR00002_00';
    private const string GAME_THAT_NOBODY_HAS = 'NPWR00003_00';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::GAME, self::POPULAR_GAME, self::GAME_THAT_NOBODY_HAS] as $npCommunicationId) {
            $this->fixture->addTitle($npCommunicationId, []);
        }

        $this->addRankedPlayers(107);
        $this->addPlayersToGame(self::POPULAR_GAME, 'IF(account_id <= 12, 100, 99)', '30');
    }

    public function testEveryGameIsCountedForThePlayersInTheTopTenThousand(): void
    {
        $this->database->exec(
            'UPDATE trophy_title_meta SET owners = 9, owners_completed = 9, recent_players = 9, difficulty = 100'
        );
        // Several players can share the last place.
        $this->database->exec(
            'UPDATE player_ranking SET ranking = CASE account_id WHEN 4 THEN 10001 ELSE 10000 END
            WHERE account_id IN (2, 3, 4)'
        );
        $this->addPlayersToGame(
            self::GAME,
            'ELT(account_id, 100, 99, 0, 100)',
            'ELT(account_id, 1, 6, 8, 1)',
            'account_id <= 4'
        );

        new HourlyCronJob($this->jobDatabase, $this->neverWait())->run();

        $this->assertSame(
            [
                [self::GAME, 3, 1, 2, '33.33'],
                [self::POPULAR_GAME, 106, 11, 0, '10.38'],
                [self::GAME_THAT_NOBODY_HAS, 0, 0, 0, '0.00'],
            ],
            $this->fetchCounts()
        );
    }

    public function testAGameIsCountedAgainWhenNobodyHasItAnyLonger(): void
    {
        $job = new HourlyCronJob($this->jobDatabase, $this->neverWait());
        $job->run();
        $this->database->exec('DELETE FROM trophy_title_player');

        $job->run();

        $this->assertSame([self::POPULAR_GAME, 0, 0, 0, '0.00'], $this->fetchCounts()[1]);
    }

    public function testTheShareOfThePlayersWhoHaveCompletedAGameIsRoundedOnce(): void
    {
        new HourlyCronJob($this->jobDatabase, $this->neverWait())->run();

        // MySQL gives the quotient 1200 / 107 four decimals: 11.2150. That would be rounded to 11.22.
        $this->assertSame([self::POPULAR_GAME, 107, 12, 0, '11.21'], $this->fetchCounts()[1]);
    }

    public function testTheJobDoesNotWaitForAScan(): void
    {
        $this->database->beginTransaction();
        $this->database->exec('UPDATE trophy_title_player SET progress = 100');
        $this->database->exec('UPDATE player_ranking SET ranking = 10001');

        new HourlyCronJob($this->jobDatabase, $this->neverWait())->run();

        $this->database->rollBack();
        $this->assertSame([self::POPULAR_GAME, 107, 12, 0, '11.21'], $this->fetchCounts()[1]);
    }

    public function testSavingStartsOverWhenSomebodyElseIsChangingAGame(): void
    {
        $sleeper = $this->standInTheWay(
            fn (): int|false => $this->database->exec("UPDATE trophy_title_meta SET message = 'Changed'")
        );

        new HourlyCronJob($this->jobDatabase, $sleeper)->run();

        $this->assertSame([3], $this->pauses);
        $this->assertSame([self::POPULAR_GAME, 107, 12, 0, '11.21'], $this->fetchCounts()[1]);
        $this->assertCount(1, $this->fetchLog());
        $this->assertStringContainsString(
            'Hourly job (saving the counts) failed, retrying in 3 s: SQLSTATE[HY000]: General error: 1205',
            $this->fetchLog()[0]
        );
    }

    public function testAGameThatSomebodyElseIsChangingDoesNotHoldUpTheOthers(): void
    {
        for ($number = 1; $number <= 100; $number++) {
            $this->fixture->addTitle(sprintf('NPWR1%04d_00', $number), []);
        }

        $this->addPlayersToGame('NPWR10100_00', '100', '1');
        $this->database->beginTransaction();
        $this->database->exec(
            "UPDATE trophy_title_meta SET message = 'Changed' WHERE np_communication_id = 'NPWR10100_00'"
        );
        $savedSoFar = [];

        new HourlyCronJob($this->jobDatabase, function () use (&$savedSoFar): void {
            $savedSoFar = $this->fetchCounts();
            $this->database->rollBack();
        })->run();

        $this->assertSame([self::POPULAR_GAME, 107, 12, 0, '11.21'], $savedSoFar[1]);
        $this->assertSame(['NPWR10100_00', 107, 107, 107, '100.00'], array_last($this->fetchCounts()));
    }

    public function testCountsOfRequestsAreDeletedWhenTheyAreOld(): void
    {
        $rateLimits = new IpRateLimitService($this->database);
        (void) $rateLimits->checkAndRecord('192.0.2.1', IpRateLimitBucket::QueuePoll);
        $this->database->exec('UPDATE ip_rate_limit SET window_start = NOW() - INTERVAL 2 HOUR');
        (void) $rateLimits->checkAndRecord('192.0.2.2', IpRateLimitBucket::QueuePoll);

        new HourlyCronJob($this->jobDatabase, $this->neverWait())->run();

        $this->assertSame([[1]], $this->fetchRows('SELECT window_start > NOW() - INTERVAL 1 HOUR FROM ip_rate_limit'));
    }

    private function addPlayersToGame(
        string $npCommunicationId,
        string $progress,
        string $daysSinceLastTrophy,
        string $players = 'TRUE',
    ): void {
        $this->fixture->execute(
            "INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum, progress,
                last_updated_date)
            SELECT ?, account_id, 0, 0, 0, 0, {$progress}, UTC_TIMESTAMP() - INTERVAL {$daysSinceLastTrophy} DAY
            FROM player WHERE {$players}",
            [$npCommunicationId]
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchCounts(): array
    {
        return $this->fetchRows(
            'SELECT np_communication_id, owners, owners_completed, recent_players, difficulty
            FROM trophy_title_meta ORDER BY np_communication_id'
        );
    }
}
