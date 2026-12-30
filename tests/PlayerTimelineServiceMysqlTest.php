<?php

declare(strict_types=1);

use PSN100\Player;
use PSN100\PlayerTimelineEntry;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class PlayerTimelineServiceMysqlTest extends TestCase
{
    public function testBothViewsRunInMysql(): void
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return;
        }

        $database->exec(
            <<<'SQL'
            INSERT INTO trophy_title (id, np_communication_id, name, detail, icon_url, platform, bronze, silver, set_version) VALUES
                (1, 'NPWR00001_00', 'With an add-on', '', '', 'PS5', 1, 1, '01.00'),
                (2, 'NPWR00002_00', 'Without', '', '', 'PS5', 1, 0, '01.00');
            INSERT INTO trophy_title_meta (np_communication_id, message, status) VALUES
                ('NPWR00001_00', '', 0), ('NPWR00002_00', '', 0);
            INSERT INTO trophy_group (np_communication_id, group_id, name, detail, icon_url, bronze, silver, gold, platinum) VALUES
                ('NPWR00001_00', 'default', 'Base game', '', '', 1, 0, 0, 0),
                ('NPWR00001_00', '001', 'Add-on', '', '', 0, 1, 0, 0),
                ('NPWR00002_00', 'default', 'Base game', '', '', 1, 0, 0, 0);
            INSERT INTO trophy (id, np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url) VALUES
                (1, 'NPWR00001_00', 'default', 0, 0, 'bronze', 'A', '', ''),
                (2, 'NPWR00001_00', '001', 1, 0, 'silver', 'B', '', ''),
                (3, 'NPWR00002_00', 'default', 0, 0, 'bronze', 'C', '', '');
            INSERT INTO trophy_meta (trophy_id, status) VALUES (1, 0), (2, 0), (3, 0);
            INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date, first_trophy_date, last_trophy_date) VALUES
                ('NPWR00001_00', 42, 1, 1, 0, 0, 100, '2026-03-01', '2024-01-01', '2026-03-01'),
                ('NPWR00002_00', 42, 1, 0, 0, 0, 100, '2025-01-01', '2025-01-01', '2025-01-01');
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) VALUES
                (1, 42, '2024-01-01', 1), (2, 42, '2026-03-01', 1), (3, 42, '2025-01-01', 1), (2, 43, '2020-01-01', 1)
            SQL
        );

        $expected = [
            PlayerTimelineView::Games->value => [
                ['With an add-on', 100, '2024-01-01', '2026-03-01'],
                ['Without', 100, '2025-01-01', '2025-01-01'],
            ],
            PlayerTimelineView::Groups->value => [
                ['With an add-on', 100, '2024-01-01', '2024-01-01'],
                ['Without', 100, '2025-01-01', '2025-01-01'],
                ['With an add-on: Add-on', 100, '2026-03-01', '2026-03-01'],
            ],
        ];

        foreach (PlayerTimelineView::cases() as $view) {
            $timeline = (new PlayerTimelineService($database))->getTimelineData(new Player(42, 'Player'), $view);

            // MySQL only warns about a hint that names a missing table or index, and then ignores it.
            $this->assertSame([], $database->query('SHOW WARNINGS')->fetchAll());
            $this->assertSame(
                $expected[$view->value],
                array_map(
                    static fn (PlayerTimelineEntry $entry): array => [
                        $entry->getFullName(),
                        $entry->getProgress(),
                        $entry->getFirstTrophyDate()->format('Y-m-d'),
                        $entry->getLastTrophyDate()->format('Y-m-d'),
                    ],
                    $timeline?->getEntries() ?? []
                )
            );
        }
    }
}
