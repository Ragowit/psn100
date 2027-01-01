<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\PlayerQueueAdminAction;
use PSN100\Admin\PlayerQueueAdminPage;
use PSN100\Admin\PlayerQueueAdminService;
use PSN100\HttpMethod;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminPlayerQueuePageTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $queue = [
            'Charlie' => ['2026-12-16 10:00:00', '203.0.113.5'],
            'Alpha' => ['2026-12-16 09:00:00', '198.51.100.7'],
            'Bravo' => ['2026-12-16 09:00:00', '203.0.113.5'],
            'Delta' => ['2026-12-16 11:00:00', '127.0.0.1'],
        ];
        foreach ($queue as $onlineId => [$requestTime, $ipAddress]) {
            $this->fixture->insert(
                'player_queue',
                ['online_id' => $onlineId, 'request_time' => $requestTime, 'ip_address' => $ipAddress]
            );
        }

        $this->fixture->addPlayer('1001', ['online_id' => 'Bravo']);
        $this->fixture->addPlayer('1002', ['online_id' => 'Delta', 'status' => PlayerStatus::FLAGGED->value]);

        foreach (['1', 'Alpha'] as $index => $scanning) {
            $this->fixture->insert('setting', ['id' => $index + 1, 'scanning' => $scanning]);
        }
    }

    public function testGetListsQueueInScanOrderWithDetails(): void
    {
        $result = $this->createPage()->handle(new AdminRequest(HttpMethod::Get, []));
        $entries = $result->entries;

        $this->assertSame(['Alpha', 'Bravo', 'Charlie', 'Delta'], array_map(
            static fn ($entry): string => $entry->getOnlineId(),
            $entries,
        ));
        $this->assertSame([1, 2, 3, 4], array_map(static fn ($entry): int => $entry->getPosition(), $entries));

        [$alpha, $bravo, $charlie, $delta] = $entries;

        $this->assertSame(2, $alpha->getScanningWorkerId());
        $this->assertFalse($alpha->isKnownPlayer());
        $this->assertSame(null, $alpha->getPlayerStatusLabel());
        $this->assertSame(1, $alpha->getIpSubmissionCount());

        $this->assertTrue($bravo->isKnownPlayer());
        $this->assertSame('Normal', $bravo->getPlayerStatusLabel());
        $this->assertSame(2, $bravo->getIpSubmissionCount());
        $this->assertSame(null, $bravo->getScanningWorkerId());

        $this->assertSame(2, $charlie->getIpSubmissionCount());
        $this->assertSame('2026-12-16 10:00:00', $charlie->getRequestTime()->format('Y-m-d H:i:s'));

        $this->assertSame('Cheater', $delta->getPlayerStatusLabel());

        $summary = $result->summary;
        $this->assertSame(4, $summary->getTotalEntries());
        $this->assertSame(3, $summary->getDistinctIpAddresses());
        $this->assertSame('2026-12-16 09:00:00', $summary->getOldestRequestTime()?->format('Y-m-d H:i:s'));
        $this->assertFalse($result->isTruncated());
        $this->assertSame(null, $result->notice);
    }

    public function testLimitKeepsPositionsAndCountsForWholeQueue(): void
    {
        $page = new PlayerQueueAdminPage(new PlayerQueueAdminService($this->database), 2);
        $result = $page->handle(new AdminRequest(HttpMethod::Get, []));

        $this->assertCount(2, $result->entries);
        $this->assertTrue($result->isTruncated());
        $this->assertSame(2, $result->entries[1]->getIpSubmissionCount());
        $this->assertSame(4, $result->summary->getTotalEntries());
    }

    public function testEmptyQueue(): void
    {
        $this->database->exec('DELETE FROM player_queue');

        $result = $this->createPage()->handle(new AdminRequest(HttpMethod::Get, []));

        $this->assertSame([], $result->entries);
        $this->assertSame(0, $result->summary->getTotalEntries());
        $this->assertSame(null, $result->summary->getOldestRequestTime());
        $this->assertFalse($result->isTruncated());
    }

    public function testPostRemovesSingleEntry(): void
    {
        $result = $this->createPage()->handle($this->post(PlayerQueueAdminAction::RemoveEntry, ['online_id' => 'Bravo']));

        $this->assertSame('Removed Bravo from the queue.', $result->notice?->text);
        $this->assertFalse($result->notice->isError);
        $this->assertSame(['Alpha', 'Charlie', 'Delta'], $this->queuedNames());
        $this->assertSame(1, $result->entries[1]->getIpSubmissionCount());
    }

    public function testPostRemovesAllEntriesFromIpAddress(): void
    {
        foreach (['203.0.113.5' => '2 entries', '198.51.100.7' => '1 entry'] as $ipAddress => $removed) {
            $result = $this->createPage()->handle(
                $this->post(PlayerQueueAdminAction::RemoveIpAddress, ['ip_address' => $ipAddress])
            );

            $this->assertSame("Removed {$removed} from {$ipAddress}.", $result->notice?->text);
            $this->assertFalse($result->notice->isError);
        }

        $this->assertSame(['Delta'], $this->queuedNames());
    }

    public function testPostSaysWhatIsWrong(): void
    {
        $invalidName = 'Please provide a valid PSN name to remove.';
        $invalidIpAddress = 'Please provide a valid IP address to remove.';
        $forms = [
            ['remove_entry', 'Zulu', '', 'Zulu is no longer in the queue.'],
            ['remove_entry', str_repeat('a', 17), '', $invalidName],
            ['remove_entry', '', '', $invalidName],
            ['remove_ip_address', '', "203.0.113.5' OR 1=1", $invalidIpAddress],
            ['remove_ip_address', 'Alpha', '', $invalidIpAddress],
            ['remove_ip_address', '', '192.0.2.1', 'No queue entries were found for 192.0.2.1.'],
            ['truncate', 'Alpha', '203.0.113.5', 'Unknown action.'],
        ];

        foreach ($forms as [$action, $onlineId, $ipAddress, $message]) {
            $fields = ['action' => $action, 'online_id' => $onlineId, 'ip_address' => $ipAddress];
            $result = $this->createPage()->handle(new AdminRequest(HttpMethod::Post, $fields));

            $this->assertSame($message, $result->notice?->text);
            $this->assertTrue($result->notice->isError);
            $this->assertCount(4, $result->entries);
        }
    }

    public function testGetIgnoresActionParameters(): void
    {
        $result = $this->createPage()->handle(new AdminRequest(
            HttpMethod::Get,
            ['action' => PlayerQueueAdminAction::RemoveEntry->value, 'online_id' => 'Alpha'],
        ));

        $this->assertSame(null, $result->notice);
        $this->assertCount(4, $this->queuedNames());
    }

    public function testThePageHasAFormForEachEntry(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $html = PageProcess::open('admin/queue.php', [], true);

        $html = PageProcess::send('admin/queue.php', PageForm::read($html, 'form:has([value="Bravo"]) button'));
        $this->assertStringContainsString('role="alert">Removed Bravo from the queue.</div>', $html);

        // Bravo and Charlie had the same address, and nobody else has Charlie's now.
        $this->assertFalse(str_contains($html, 'Remove all from IP'));
        $this->assertSame(['Alpha', 'Charlie', 'Delta'], $this->queuedNames());
    }

    private function createPage(): PlayerQueueAdminPage
    {
        return new PlayerQueueAdminPage(new PlayerQueueAdminService($this->database));
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(PlayerQueueAdminAction $action, array $fields): AdminRequest
    {
        return new AdminRequest(HttpMethod::Post, ['action' => $action->value] + $fields);
    }

    /**
     * @return list<string>
     */
    private function queuedNames(): array
    {
        return $this->fixture->execute('SELECT online_id FROM player_queue ORDER BY online_id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
