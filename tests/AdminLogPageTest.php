<?php

declare(strict_types=1);

use PSN100\Admin\AdminNotice;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\LogEntry;
use PSN100\Admin\LogPage;
use PSN100\Admin\LogService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminLogPageTest extends MysqlTestCase
{
    /** @var list<int> */
    private array $ids = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->ids = array_map(
            fn (string $time): int => $this->fixture->insert('log', ['time' => $time, 'message' => "Written {$time}"]),
            ['2026-05-01 10:00:00', '2026-04-30 10:00:00', '2026-05-02 10:00:00']
        );
    }

    public function testListsTheEntriesInTheOrderTheyWereWritten(): void
    {
        $page = new LogPage(new LogService($this->database), 2);

        foreach ([1 => [$this->ids[0], $this->ids[1]], 2 => [$this->ids[2]], 3 => [$this->ids[2]]] as $number => $ids) {
            $result = $page->handle(new AdminRequest('GET', []), ['page' => (string) $number]);

            $this->assertSame($ids, array_map(static fn (LogEntry $entry): int => $entry->id, $result->entries));
            $this->assertSame(2, $result->paginator->getLastPage());
            $this->assertSame(null, $result->notice);
        }

        $entry = $page->handle(new AdminRequest('GET', []), [])->entries[0];
        $this->assertSame('2026-05-01T10:00:00+00:00', $entry->time->format(DATE_ATOM));
        $this->assertSame('Written 2026-05-01 10:00:00', $entry->messageHtml);
    }

    public function testDeletesTheEntriesThatAreTicked(): void
    {
        [$first, $second, $third] = $this->ids;
        $notice = $this->post(['delete_selected' => '1', 'delete_ids' => ["{$first}", "{$third}", "{$third}", 'x', '0']]);

        $this->assertSame([false, '2 log entries are deleted.'], [$notice->isError, $notice->text]);
        $this->assertSame([$second], $this->fetchIds());
    }

    public function testDeletesOnlyTheEntryWhoseButtonIsPressed(): void
    {
        [$first, $second, $third] = $this->ids;
        $notice = $this->post(['delete_id' => "{$second}", 'delete_ids' => ["{$first}"]]);

        $this->assertSame([false, '1 log entry is deleted.'], [$notice->isError, $notice->text]);
        $this->assertSame([$first, $third], $this->fetchIds());
    }

    public function testSaysWhenThereWasNothingToDelete(): void
    {
        $missing = (string) ($this->ids[2] + 1);

        foreach ([[], ['delete_ids' => 'x'], ['delete_ids' => ['x']], ['delete_id' => '-1']] as $fields) {
            $notice = $this->post($fields);
            $this->assertSame([true, 'Select the log entries to delete.'], [$notice->isError, $notice->text]);
        }

        foreach ([['delete_ids' => [$missing]], ['delete_id' => $missing]] as $fields) {
            $notice = $this->post($fields);
            $this->assertSame([true, 'The log entries are already deleted.'], [$notice->isError, $notice->text]);
        }

        $this->assertSame($this->ids, $this->fetchIds());
    }

    public function testShowsTheEntriesInAFormThatDeletesThem(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $this->fixture->execute("UPDATE log SET message = '<b> (trophy 7)' WHERE id = ?", [$this->ids[0]]);

        $html = PageProcess::open('admin/log.php', [], true);

        $this->assertStringContainsString('<td>&lt;b&gt; (trophy <a href="/trophy/7">7</a>)</td>', $html);
        $this->assertStringContainsString('datetime="2026-05-01T10:00:00+00:00"', $html);

        preg_match_all('/name="delete_ids\[]"\s+value="(\d+)"\s+aria-label="Select log entry #(\d+)"/', $html, $boxes);
        $this->assertSame(array_fill(0, 2, array_map(strval(...), $this->ids)), array_slice($boxes, 1));

        $html = PageProcess::send('admin/log.php', [
            ...PageForm::read($html, '#log-entries-form input'),
            'delete_ids' => [(string) $this->ids[0], (string) $this->ids[2]],
            'delete_selected' => '1',
        ]);
        $this->assertStringContainsString('2 log entries are deleted.', $html);
        $this->assertSame([$this->ids[1]], $this->fetchIds());

        $this->post(['delete_id' => (string) $this->ids[1]]);
        $this->assertStringContainsString('No log entries found.', PageProcess::open('admin/log.php', [], true));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function post(array $fields): AdminNotice
    {
        return LogPage::fromDatabase($this->database)->handle(new AdminRequest('POST', $fields), [])->notice
            ?? throw new LogicException('The page says nothing.');
    }

    /**
     * @return list<int>
     */
    private function fetchIds(): array
    {
        return $this->fixture->execute('SELECT id FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }
}
