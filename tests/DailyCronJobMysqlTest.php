<?php

declare(strict_types=1);

use PSN100\Cron\DailyCronJob;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class DailyCronJobMysqlTest extends TestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string DELISTED_GAME = 'NPWR00002_00';
    private const string NEW_GAME = 'NPWR00003_00';

    /** The trophies in GAME, by how many of the top 10,000 players have them. The last one is unobtainable. */
    private const array TROPHY_OWNERS = [1, 3, 24, 0, 24];

    public function testEveryTrophyGetsItsRarityAndEveryGameItsPoints(): void
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return;
        }

        $fixture = new MysqlTrophyFixture($database);
        $fixture->addTitle(self::GAME, ['default' => array_fill(0, count(self::TROPHY_OWNERS), 'bronze')]);
        $fixture->addTitle(self::DELISTED_GAME, ['default' => ['bronze']]);
        $fixture->addTitle(self::NEW_GAME, ['default' => ['bronze']]);
        $fixture->setUnobtainable(self::GAME, 4);
        // The hourly job hasn't counted everyone who has the new game yet.
        foreach ([[self::GAME, 0, 6600], [self::DELISTED_GAME, 1, 6600], [self::NEW_GAME, 0, 10]] as $title) {
            [$npCommunicationId, $status, $owners] = $title;
            $fixture->execute(
                'UPDATE trophy_title_meta SET status = ?, owners = ? WHERE np_communication_id = ?',
                [$status, $owners, $npCommunicationId]
            );
        }

        for ($player = 1; $player <= 25; $player++) {
            $isRanked = $player < 25;
            $fixture->addPlayer((string) $player);
            $fixture->execute(
                'INSERT INTO player_ranking (account_id, ranking, ranking_country, rarity_ranking,
                    rarity_ranking_country, in_game_rarity_ranking, in_game_rarity_ranking_country)
                VALUES (?, ?, 1, 1, 1, 1, 1)',
                [$player, $isRanked ? $player : 10_001]
            );
            $fixture->earn(self::GAME, (string) $player, array_fill_keys(
                array_keys(array_filter(
                    self::TROPHY_OWNERS,
                    static fn (int $owners): bool => !$isRanked || $player <= $owners
                )),
                '2026-01-01 00:00:00'
            ));
            $fixture->earn(self::DELISTED_GAME, (string) $player, [0 => null]);
            $fixture->earn(self::NEW_GAME, (string) $player, [0 => null]);
        }

        new DailyCronJob($database, rankedOwnerSnapshotBatchSize: 10, batchDelaySeconds: 0)->run();

        $this->assertSame(
            [
                [1, '0.01', 'LEGENDARY', 9999, '0.02', 'LEGENDARY', 6599],
                [3, '0.03', 'EPIC', 3332, '0.05', 'LEGENDARY', 2199],
                [24, '0.24', 'RARE', 415, '0.36', 'LEGENDARY', 274],
                [0, '0.00', 'LEGENDARY', 10000, '0.00', 'LEGENDARY', 0],
                [24, '0.24', 'NONE', 0, '0.36', 'NONE', 0],
                [24, '0.24', 'NONE', 0, '0.36', 'NONE', 0],
                [24, '0.24', 'RARE', 415, '100.00', 'COMMON', 0],
            ],
            $fixture->execute(
                'SELECT tm.owners, tm.rarity_percent, tm.rarity_name, tm.rarity_point, tm.in_game_rarity_percent,
                    tm.in_game_rarity_name, tm.in_game_rarity_point
                FROM trophy_meta tm
                JOIN trophy t ON t.id = tm.trophy_id
                ORDER BY t.np_communication_id, t.order_id'
            )->fetchAll(PDO::FETCH_NUM)
        );
        $this->assertSame(
            [[23746, 9072], [0, 0], [415, 0]],
            $fixture->execute(
                'SELECT rarity_points, in_game_rarity_points FROM trophy_title_meta ORDER BY np_communication_id'
            )->fetchAll(PDO::FETCH_NUM)
        );
    }
}
