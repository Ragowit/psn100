<?php

declare(strict_types=1);

use PSN100\Admin\LogEntry;
use PSN100\Admin\LogEntryFormatter;
use PSN100\Admin\LogService;
use PSN100\Paginator;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminLogServiceTest extends MysqlTestCase
{
    private LogService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new LogService($this->database, new LogEntryFormatter($this->database));
    }

    public function testListsAPageOfFormattedEntriesInTheOrderTheyWereWritten(): void
    {
        $this->fixture->addGame('NPWR47160_00', ['id' => 59688, 'name' => 'Food Truck Kingdom']);
        $message = 'SET VERSION for Food Truck Kingdom. NPWR47160_00, default, Food Truck Kingdom';
        $ids = [
            $this->addEntry($message, '2024-05-01 10:00:00'),
            $this->addEntry('Written before the first one', '2024-04-30 10:00:00'),
            $this->addEntry('Last'),
        ];

        $entries = $this->service->fetchEntries(new Paginator(1, 3, 2));

        $this->assertSame([$ids[0], $ids[1]], array_map(static fn (LogEntry $entry): int => $entry->getId(), $entries));
        $this->assertSame('2024-05-01 10:00:00 UTC', $entries[0]->getTime()->format('Y-m-d H:i:s e'));
        $this->assertStringContainsString('/game/59688-food-truck-kingdom', $entries[0]->getFormattedMessage());
        $this->assertSame(
            ['Last'],
            array_map(
                static fn (LogEntry $entry): string => $entry->getFormattedMessage(),
                $this->service->fetchEntries(new Paginator(2, 3, 2))
            )
        );
    }

    public function testDeletesOneEntryAtATime(): void
    {
        $id = $this->addEntry('First');
        $this->addEntry('Second');

        $this->assertTrue($this->service->deleteLogById($id));
        $this->assertFalse($this->service->deleteLogById($id));
        $this->assertSame(1, $this->service->countEntries());
    }

    public function testDeletesSeveralEntriesAndCountsThem(): void
    {
        [$first, $second, $third] = [$this->addEntry('First'), $this->addEntry('Second'), $this->addEntry('Third')];

        $this->assertSame(2, $this->service->deleteLogsByIds([$first, $third, $third + 1]));
        $this->assertSame(0, $this->service->deleteLogsByIds([]));
        $this->assertSame(1, $this->service->countEntries());
        $this->assertTrue($this->service->deleteLogById($second));
    }

    private function addEntry(string $message, string $time = '2024-05-02 10:00:00'): int
    {
        return $this->fixture->insert('log', ['time' => $time, 'message' => $message]);
    }
}
