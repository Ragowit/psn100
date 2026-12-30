<?php

declare(strict_types=1);

use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerAdvisorService;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class PlayerAdvisorServiceMysqlTest extends TestCase
{
    public function testListsTheTrophiesTheCountCounts(): void
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return;
        }

        // Trophy 2 is earned, 3 is started, 4 is unobtainable, 5 is in a merged game and 6 in a completed one.
        $database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (id, np_communication_id, name, detail, icon_url, platform, bronze, silver, set_version) VALUES
                (1, 'NPWR00001_00', 'Started', '', '', 'PS5', 1, 2, '01.00'),
                (2, 'NPWR00002_00', 'Merged', '', '', 'PS5', 1, 0, '01.00'),
                (3, 'NPWR00003_00', 'Completed', '', '', 'PS5', 1, 0, '01.00');
            INSERT INTO trophy_title_meta (np_communication_id, message, status) VALUES
                ('NPWR00001_00', '', 0), ('NPWR00002_00', '', 2), ('NPWR00003_00', '', 0);
            INSERT INTO trophy (id, np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url, progress_target_value) VALUES
                (1, 'NPWR00001_00', 'default', 0, 0, 'bronze', 'A', '', '', NULL),
                (2, 'NPWR00001_00', 'default', 1, 0, 'silver', 'B', '', '', NULL),
                (3, 'NPWR00001_00', 'default', 2, 0, 'silver', 'C', '', '', 100),
                (4, 'NPWR00001_00', 'default', 3, 0, 'gold', 'D', '', '', NULL),
                (5, 'NPWR00002_00', 'default', 0, 0, 'bronze', 'E', '', '', NULL),
                (6, 'NPWR00003_00', 'default', 0, 0, 'bronze', 'F', '', '', NULL);
            INSERT INTO trophy_meta (trophy_id, rarity_percent, status, rarity_name) VALUES
                (1, 5, 0, 'RARE'), (2, 50, 0, 'COMMON'), (3, 25, 0, 'COMMON'), (4, 1, 1, 'NONE'), (5, 9, 0, 'RARE'), (6, 9, 0, 'RARE');
            INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date) VALUES
                ('NPWR00001_00', 42, 0, 1, 0, 0, 40, '2024-01-01'),
                ('NPWR00002_00', 42, 0, 0, 0, 0, 0, '2024-01-01'),
                ('NPWR00003_00', 42, 1, 0, 0, 0, 100, '2024-01-01');
            INSERT INTO trophy_earned (trophy_id, account_id, progress, earned) VALUES
                (2, 42, NULL, 1), (3, 42, 25, 0), (1, 43, NULL, 1), (6, 42, NULL, 1)
            SQL
        );

        $service = new PlayerAdvisorService($database);
        $player = new Player(42, 'Player');
        $allPlatforms = new PlatformFilter();
        $paginator = $service->createPaginator($player, $allPlatforms, 1);
        $trophies = $service->getTrophies($player, $allPlatforms, RarityScale::Rarity, $paginator);

        // MySQL only warns about a hint that names a missing index, and then ignores it.
        $this->assertSame([], $database->query('SHOW WARNINGS')->fetchAll());
        $this->assertSame([3, 1], array_map(static fn (PlayerTrophy $trophy): int => $trophy->trophy->id, $trophies));
        $this->assertSame([25, 100], [$trophies[0]->progress, $trophies[0]->trophy->progressTarget]);
        $this->assertSame(2, $paginator->getTotalCount());
        $this->assertSame(
            0,
            $service->createPaginator($player, new PlatformFilter([Platform::Ps4]), 1)->getTotalCount()
        );
    }
}
