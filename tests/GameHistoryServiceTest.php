<?php

declare(strict_types=1);

use PSN100\GameHistoryService;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameHistoryServiceTest extends MysqlTestCase
{
    private GameHistoryService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR00001_00', ['id' => 42]);
        $this->service = new GameHistoryService($this->database);
    }

    public function testListsTheLatestChangesFirstWithTheirGroupsAndTrophies(): void
    {
        $this->fixture->addTrophy('NPWR00001_00', 'default', 1, 'bronze');
        $this->fixture->addTrophy('NPWR00001_00', '001', 5, 'bronze', meta: ['status' => 1]);
        $this->fixture->addTrophy('NPWR00001_00', '001', 6, 'bronze');
        $this->addHistory(1, '2024-02-01 10:11:12', ['detail' => 'Detail A', 'icon_url' => 'icon-a.png', 'set_version' => '01.00']);
        $this->addHistory(2, '2024-03-05 05:04:03', ['detail' => 'Detail B', 'icon_url' => '.png', 'set_version' => '01.10']);
        $this->addGroup(1, 'default', 'Base');
        $this->addGroup(2, '001', 'Expansion');
        $this->addTrophy(1, 'default', 1, 'First Trophy');
        $this->addTrophy(2, '001', 5, 'Challenger', 100);

        $entries = $this->service->getHistoryForGame(42);

        $this->assertSame([2, 1], array_column($entries, 'historyId'));
        $this->assertSame(
            ['2024-03-05 05:04:03', '2024-02-01 10:11:12'],
            array_map(static fn (array $entry): string => $entry['discoveredAt']->format('Y-m-d H:i:s'), $entries)
        );
        $this->assertSame(
            [
                ['detail' => 'Detail B', 'icon_url' => '.png', 'set_version' => '01.10'],
                ['detail' => 'Detail A', 'icon_url' => 'icon-a.png', 'set_version' => '01.00'],
            ],
            array_column($entries, 'title')
        );
        $this->assertSame(
            [
                [['group_id' => '001', 'name' => 'Expansion', 'detail' => 'About Expansion', 'icon_url' => 'Expansion.png']],
                [['group_id' => 'default', 'name' => 'Base', 'detail' => 'About Base', 'icon_url' => 'Base.png']],
            ],
            array_column($entries, 'groups')
        );
        $this->assertSame(
            [
                [[
                    'group_id' => '001',
                    'order_id' => 5,
                    'name' => 'Challenger',
                    'detail' => 'About Challenger',
                    'icon_url' => 'Challenger.png',
                    'progress_target_value' => 100,
                    'is_unobtainable' => true,
                ]],
                [[
                    'group_id' => 'default',
                    'order_id' => 1,
                    'name' => 'First Trophy',
                    'detail' => 'About First Trophy',
                    'icon_url' => 'First Trophy.png',
                    'progress_target_value' => null,
                    'is_unobtainable' => false,
                ]],
            ],
            array_column($entries, 'trophies')
        );
    }

    public function testAGameWithoutChangesHasNoHistory(): void
    {
        $this->assertSame([], $this->service->getHistoryForGame(42));
        $this->assertSame([], $this->service->getHistoryForGame(1));
    }

    public function testTheBaseGameComesBeforeTheAddOnsInTheirOrder(): void
    {
        $this->addHistory(3, '2024-04-01 00:00:00');

        foreach (['002', 'default', '001', '101', '201', '102', '202', '103'] as $groupId) {
            $this->addGroup(3, $groupId, "Group {$groupId}");
        }

        $trophies = ['102:6', '001:3', 'default:1', '202:9', '103:7', '001:2', '201:8', 'default:0', '101:5', '002:4'];
        foreach ($trophies as $trophy) {
            [$groupId, $orderId] = explode(':', $trophy);
            $this->addTrophy(3, $groupId, (int) $orderId, "Trophy {$orderId}");
        }

        [$entry] = $this->service->getHistoryForGame(42);

        $this->assertSame(null, $entry['title']);
        $this->assertSame(
            ['default', '001', '002', '101', '102', '103', '201', '202'],
            array_column($entry['groups'], 'group_id')
        );
        $this->assertSame(
            ['default:0', 'default:1', '001:2', '001:3', '002:4', '101:5', '102:6', '103:7', '201:8', '202:9'],
            array_map(
                static fn (array $trophy): string => "{$trophy['group_id']}:{$trophy['order_id']}",
                $entry['trophies']
            )
        );
    }

    /**
     * @param array<string, string> $columns of trophy_title_history
     */
    private function addHistory(int $id, string $discoveredAt, array $columns = []): void
    {
        $this->fixture->insert(
            'trophy_title_history',
            ['id' => $id, 'trophy_title_id' => 42, 'discovered_at' => $discoveredAt, ...$columns]
        );
    }

    private function addGroup(int $historyId, string $groupId, string $name): void
    {
        $this->fixture->insert('trophy_group_history', [
            'title_history_id' => $historyId,
            'group_id' => $groupId,
            'name' => $name,
            'detail' => "About {$name}",
            'icon_url' => "{$name}.png",
        ]);
    }

    private function addTrophy(int $historyId, string $groupId, int $orderId, string $name, ?int $target = null): void
    {
        $this->fixture->insert('trophy_history', [
            'title_history_id' => $historyId,
            'group_id' => $groupId,
            'order_id' => $orderId,
            'name' => $name,
            'detail' => "About {$name}",
            'icon_url' => "{$name}.png",
            'progress_target_value' => $target,
        ]);
    }
}
