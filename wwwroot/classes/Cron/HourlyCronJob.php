<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\IpRateLimitService;
use PSN100\Psn100Logger;

/**
 * Counts who has each game among the 10,000 highest ranked players, who has completed it, and who has played it the
 * last week.
 */
final readonly class HourlyCronJob implements CronJobInterface
{
    private CronJobSteps $steps;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, \Closure $sleeper = sleep(...))
    {
        $this->steps = new CronJobSteps('Hourly job', new Psn100Logger($database), $sleeper);
    }

    #[\Override]
    public function run(): void
    {
        // The scans must not have to wait for what the job reads.
        $this->database->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        $this->steps->run('counting players', $this->countPlayers(...));
        $this->steps->runInRanges(
            'saving the counts',
            fn (): array => KeyRanges::ofGames($this->database),
            $this->savePlayerCounts(...)
        );
        $this->steps->run('old rate limits', new IpRateLimitService($this->database)->deleteOld(...));
    }

    private function countPlayers(): void
    {
        $this->database->exec('DROP TEMPORARY TABLE IF EXISTS tmp_title_players');
        $this->database->exec(
            <<<'SQL'
            CREATE TEMPORARY TABLE tmp_title_players (PRIMARY KEY (np_communication_id))
            SELECT
                ttp.np_communication_id,
                COUNT(*) AS owners,
                SUM(ttp.progress = 100) AS owners_completed,
                SUM(ttp.last_updated_date >= UTC_TIMESTAMP() - INTERVAL 7 DAY) AS recent_players
            FROM
                player_ranking r
                JOIN trophy_title_player ttp ON ttp.account_id = r.account_id
            WHERE
                r.ranking <= 10000
            GROUP BY
                ttp.np_communication_id
            SQL
        );
    }

    private function savePlayerCounts(string $firstGame, string $lastGame): void
    {
        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE
                trophy_title_meta ttm
                LEFT JOIN tmp_title_players tp ON tp.np_communication_id = ttm.np_communication_id
            SET
                ttm.owners = IFNULL(tp.owners, 0),
                ttm.owners_completed = IFNULL(tp.owners_completed, 0),
                ttm.recent_players = IFNULL(tp.recent_players, 0),
                ttm.difficulty = IFNULL(tp.owners_completed / tp.owners * 100, 0)
            WHERE
                ttm.np_communication_id BETWEEN :first_game AND :last_game
            SQL
        );
        $query->execute(['first_game' => $firstGame, 'last_game' => $lastGame]);
    }
}
