<?php

declare(strict_types=1);

use PSN100\Cron\HourlyCronJob;
use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class HourlyCronJobMysqlTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';

    private const string GAME_THAT_NOBODY_HAS = 'NPWR00002_00';

    public function testEveryGameIsCountedForThePlayersInTheTopTenThousand(): void
    {
        $fixture = new MysqlTrophyFixture($this->database);
        $fixture->addTitle(self::GAME, []);
        $fixture->addTitle(self::GAME_THAT_NOBODY_HAS, []);
        $fixture->execute(
            'UPDATE trophy_title_meta SET owners = 9, owners_completed = 9, recent_players = 9, difficulty = 100'
        );

        // Several players can share the last place.
        $players = [[1, 100, 1], [10_000, 99, 6], [10_000, 0, 8], [10_001, 100, 1]];

        foreach ($players as $index => [$ranking, $progress, $daysSinceLastTrophy]) {
            $accountId = (string) ($index + 1);
            $fixture->addPlayer($accountId);
            $fixture->execute(
                'INSERT INTO player_ranking (account_id, ranking, ranking_country, rarity_ranking,
                    rarity_ranking_country, in_game_rarity_ranking, in_game_rarity_ranking_country)
                VALUES (?, ?, 1, 1, 1, 1, 1)',
                [$accountId, $ranking]
            );
            $fixture->execute(
                'INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum,
                    progress, last_updated_date)
                VALUES (?, ?, 0, 0, 0, 0, ?, UTC_TIMESTAMP() - INTERVAL ? DAY)',
                [self::GAME, $accountId, $progress, $daysSinceLastTrophy]
            );
        }

        $this->runJob();

        $this->assertSame(
            [[self::GAME, 3, 1, 2, '33.33'], [self::GAME_THAT_NOBODY_HAS, 0, 0, 0, '0.00']],
            $this->database
                ->query(
                    'SELECT np_communication_id, owners, owners_completed, recent_players, difficulty
                    FROM trophy_title_meta ORDER BY np_communication_id'
                )
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testCountsOfRequestsAreDeletedWhenTheyAreOld(): void
    {
        $rateLimits = new IpRateLimitService($this->database);
        (void) $rateLimits->checkAndRecord('192.0.2.1', IpRateLimitBucket::QueuePoll);
        $this->database->exec('UPDATE ip_rate_limit SET window_start = NOW() - INTERVAL 2 HOUR');
        (void) $rateLimits->checkAndRecord('192.0.2.2', IpRateLimitBucket::QueuePoll);

        $this->runJob();

        $this->assertSame(
            [[1]],
            $this->database
                ->query('SELECT window_start > NOW() - INTERVAL 1 HOUR FROM ip_rate_limit')
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    private function runJob(): void
    {
        new HourlyCronJob(
            $this->database,
            sleeper: static fn (int $seconds): never => throw new LogicException('The job failed.')
        )->run();
    }
}
