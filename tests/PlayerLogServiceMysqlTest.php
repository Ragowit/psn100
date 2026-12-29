<?php

declare(strict_types=1);

use PSN100\PlayerLogEntry;
use PSN100\PlayerLogFilter;
use PSN100\PlayerLogService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class PlayerLogServiceMysqlTest extends TestCase
{
    private const int ACCOUNT_ID = 42;

    public function testEveryViewListsTheTrophiesTheCountCounts(): void
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return;
        }

        // Trophies 1 and 2 have the same date, 4 is unobtainable, 5 is only started, 6 is in a merged game
        // and 7 is in a game that the player has hidden since.
        $database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (id, np_communication_id, name, detail, icon_url, platform, set_version) VALUES
                (1, 'NPWR00001_00', 'PS4 game', '', '', 'PS4', '01.00'),
                (2, 'NPWR00002_00', 'PS5 game', '', '', 'PS5', '01.00'),
                (3, 'NPWR00003_00', 'Merged', '', '', 'PS5', '01.00'),
                (4, 'NPWR00004_00', 'Hidden', '', '', 'PS5', '01.00');
            INSERT INTO trophy_title_meta (np_communication_id, message, status) VALUES
                ('NPWR00001_00', '', 0), ('NPWR00002_00', '', 0), ('NPWR00003_00', '', 2), ('NPWR00004_00', '', 0);
            INSERT INTO trophy (id, np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url) VALUES
                (1, 'NPWR00001_00', 'default', 0, 0, 'bronze', 'A', '', ''),
                (2, 'NPWR00001_00', 'default', 1, 0, 'silver', 'B', '', ''),
                (3, 'NPWR00002_00', 'default', 0, 0, 'gold', 'C', '', ''),
                (4, 'NPWR00001_00', 'default', 2, 0, 'gold', 'D', '', ''),
                (5, 'NPWR00001_00', 'default', 3, 0, 'gold', 'E', '', ''),
                (6, 'NPWR00003_00', 'default', 0, 0, 'bronze', 'F', '', ''),
                (7, 'NPWR00004_00', 'default', 0, 0, 'bronze', 'G', '', '');
            INSERT INTO trophy_meta (trophy_id, rarity_percent, in_game_rarity_percent, status, rarity_name) VALUES
                (1, 5, 50, 0, 'RARE'), (2, 5, 40, 0, 'RARE'), (3, 1, 60, 0, 'EPIC'),
                (4, 1, 1, 1, 'NONE'), (5, 1, 1, 0, 'EPIC'), (6, 1, 1, 0, 'EPIC'), (7, 1, 1, 0, 'EPIC');
            INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date) VALUES
                ('NPWR00001_00', 42, 1, 1, 0, 0, 50, '2026-01-02'),
                ('NPWR00002_00', 42, 0, 0, 1, 0, 100, '2026-01-01'),
                ('NPWR00003_00', 42, 1, 0, 0, 0, 100, '2026-01-04');
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) VALUES
                (1, 42, '2026-01-02', 1), (2, 42, '2026-01-02', 1), (3, 42, '2026-01-01', 1), (4, 42, '2026-01-03', 1),
                (5, 42, NULL, 0), (6, 42, '2026-01-04', 1), (7, 42, '2026-01-06', 1), (3, 43, '2026-01-05', 1)
            SQL
        );

        $expected = [
            'date' => [[1, 2, 3], [1, 2], [3]],
            'rarity' => [[3, 1, 2], [1, 2], [3]],
            'difficulty' => [[2, 1, 3], [2, 1], [3]],
        ];
        $service = new PlayerLogService($database);

        foreach ($expected as $sort => $trophyIdsByPlatform) {
            foreach ([[], ['ps4' => '1'], ['ps5' => '1']] as $index => $platforms) {
                $filter = PlayerLogFilter::fromArray(['sort' => $sort, ...$platforms]);
                $trophyIds = [];

                // One trophy per page, so that trophies with the same date must keep their order.
                for ($page = 0; $page < $service->countTrophies(self::ACCOUNT_ID, $filter); $page++) {
                    $trophies = $service->getTrophies(self::ACCOUNT_ID, $filter, $page, 1);

                    // MySQL only warns about a hint that names a missing table or index, and then ignores it.
                    $this->assertSame([], $database->query('SHOW WARNINGS')->fetchAll());
                    array_push($trophyIds, ...array_map(
                        static fn (PlayerLogEntry $trophy): int => $trophy->getTrophyId(),
                        $trophies
                    ));
                }

                $this->assertSame($trophyIdsByPlatform[$index], $trophyIds);
            }
        }
    }
}
