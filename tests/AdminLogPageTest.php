<?php

declare(strict_types=1);

use PSN100\Admin\LogEntryFormatter;
use PSN100\Admin\LogPage;
use PSN100\Admin\LogPageResult;
use PSN100\Admin\LogService;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminLogPageTest extends MysqlTestCase
{
    public function testDeletesTheSelectedEntries(): void
    {
        $first = $this->addEntry();
        $second = $this->addEntry();
        $this->addEntry();

        $result = $this->post(
            ['delete_ids' => [(string) $first, (string) $second, 'invalid', (string) $second], 'delete_selected' => '1']
        );

        $this->assertSame("Deleted 2 log entries (IDs: {$first}, {$second}).", $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertCount(1, $result->getEntries());
    }

    public function testSaysSoWhenNoneOfTheSelectedEntriesExists(): void
    {
        $missing = $this->addEntry() + 1;

        $result = $this->post(['delete_ids' => [(string) $missing, '0', 'abc'], 'delete_selected' => '1']);

        $this->assertSame('No matching log entries were found for the selected IDs.', $result->getErrorMessage());
        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertCount(1, $result->getEntries());
    }

    private function addEntry(): int
    {
        return $this->fixture->insert('log', ['message' => 'Something happened']);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): LogPageResult
    {
        $service = new LogService($this->database, new LogEntryFormatter($this->database));

        return new LogPage($service, 10)->handle([], $fields, 'POST');
    }
}
