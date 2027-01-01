<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\DatabaseTransaction;
use PSN100\GameAvailabilityStatus;
use PSN100\Psn100Logger;
use PSN100\RarityScale;
use PSN100\TrophyMetaStatus;
use PSN100\TrophyRarityName;

/**
 * Calculates how rare every trophy is among the 10,000 highest ranked players, and how many points that gives.
 *
 * Everything is done a little at a time, so that the scans and the visitors don't have to wait.
 */
final readonly class DailyCronJob implements CronJobInterface
{
    private const int PLAYERS_PER_BATCH = 100;

    private const int GAMES_PER_BATCH = 100;

    private CronJobSteps $steps;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private PDO $database, private \Closure $sleeper = sleep(...))
    {
        $this->steps = new CronJobSteps('Daily job', new Psn100Logger($database), $sleeper);
    }

    #[\Override]
    public function run(): void
    {
        // The scans must not have to wait for what the job reads.
        $this->database->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        $this->steps->run('counting owners', $this->countOwners(...));
        $games = $this->steps->run('listing games', $this->fetchGames(...));

        foreach (array_chunk($games, self::GAMES_PER_BATCH) as $batch) {
            $this->steps->run(
                'saving the rarity',
                fn () => DatabaseTransaction::run(
                    $this->database,
                    fn () => $this->saveRarity($batch[0], array_last($batch))
                )
            );
        }
    }

    private function countOwners(): void
    {
        $this->database->exec('DROP TEMPORARY TABLE IF EXISTS tmp_trophy_owners');
        $this->database->exec(
            'CREATE TEMPORARY TABLE tmp_trophy_owners (
                trophy_id BIGINT UNSIGNED PRIMARY KEY,
                owners INT UNSIGNED NOT NULL
            )'
        );

        $query = $this->database->prepare('SELECT account_id FROM player_ranking WHERE ranking <= 10000');
        $query->execute();
        /** @var list<int> $accountIds */
        $accountIds = $query->fetchAll(PDO::FETCH_COLUMN);

        foreach (array_chunk($accountIds, self::PLAYERS_PER_BATCH) as $batch) {
            $this->addOwners($batch);
            ($this->sleeper)(1);
        }
    }

    /**
     * @param non-empty-list<int> $accountIds
     */
    private function addOwners(array $accountIds): void
    {
        $placeholders = implode(', ', array_fill(0, count($accountIds), '?'));

        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO tmp_trophy_owners (trophy_id, owners)
            SELECT * FROM (
                SELECT trophy_id, COUNT(*) AS owners
                FROM trophy_earned FORCE INDEX (idx_te_account_trophy)
                WHERE account_id IN ({$placeholders}) AND earned = 1
                GROUP BY trophy_id
            ) batch
            ON DUPLICATE KEY UPDATE owners = tmp_trophy_owners.owners + batch.owners
            SQL
        );
        $query->execute($accountIds);
    }

    /**
     * @return list<string>
     */
    private function fetchGames(): array
    {
        $query = $this->database->prepare(
            'SELECT np_communication_id FROM trophy_title_meta ORDER BY np_communication_id'
        );
        $query->execute();

        /** @var list<string> */
        return $query->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Trophies that can't be earned any longer, and those in games that don't count, have no name for their rarity and
     * give no points.
     *
     * The points come from the number of owners, because MySQL rounds a percentage: 1 of 6,600 would count as 0.02%.
     */
    private function saveRarity(string $firstGame, string $lastGame): void
    {
        $counts = 'ttm.status = ' . GameAvailabilityStatus::NORMAL->value
            . ' AND tm.status = ' . TrophyMetaStatus::Obtainable->value;
        $none = TrophyRarityName::None->toSqlLiteral();
        $percent = 'IFNULL(o.owners, 0) / 100';
        $name = RarityScale::Rarity->toSqlCase($percent);
        $inGamePercent = 'IFNULL(LEAST(o.owners / NULLIF(ttm.owners, 0) * 100, 100), 0)';
        $inGameName = RarityScale::Difficulty->toSqlCase($inGamePercent);

        $query = $this->database->prepare(
            <<<SQL
            UPDATE
                trophy_title_meta ttm
                JOIN trophy t ON t.np_communication_id = ttm.np_communication_id
                JOIN trophy_meta tm ON tm.trophy_id = t.id
                LEFT JOIN tmp_trophy_owners o ON o.trophy_id = t.id
            SET
                tm.owners = IFNULL(o.owners, 0),
                tm.rarity_percent = {$percent},
                tm.rarity_name = IF({$counts}, {$name}, {$none}),
                tm.rarity_point = IF({$counts}, IFNULL(GREATEST(10000 DIV o.owners, 1) - 1, 10000), 0),
                tm.in_game_rarity_percent = {$inGamePercent},
                tm.in_game_rarity_name = IF({$counts}, {$inGameName}, {$none}),
                tm.in_game_rarity_point = IF({$counts}, IFNULL(GREATEST(ttm.owners DIV o.owners, 1) - 1, 0), 0)
            WHERE
                ttm.np_communication_id BETWEEN :first_game AND :last_game
            SQL
        );
        $query->execute(['first_game' => $firstGame, 'last_game' => $lastGame]);

        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE
                trophy_title_meta ttm
                JOIN (
                    SELECT
                        t.np_communication_id,
                        SUM(tm.rarity_point) AS rarity_points,
                        SUM(tm.in_game_rarity_point) AS in_game_rarity_points
                    FROM
                        trophy t
                        JOIN trophy_meta tm ON tm.trophy_id = t.id
                    WHERE
                        t.np_communication_id BETWEEN :first_game AND :last_game
                    GROUP BY
                        t.np_communication_id
                ) total ON total.np_communication_id = ttm.np_communication_id
            SET
                ttm.rarity_points = total.rarity_points,
                ttm.in_game_rarity_points = total.in_game_rarity_points
            SQL
        );
        $query->execute(['first_game' => $firstGame, 'last_game' => $lastGame]);
    }
}
