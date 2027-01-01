<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\PlayerQueueAdminAction;
use PSN100\Admin\PlayerQueueAdminPage;
use PSN100\Admin\PlayerQueueAdminService;
use PSN100\HttpMethod;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';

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
        $entries = $result->getEntries();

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

        $this->assertSame('1001', $bravo->getAccountId());
        $this->assertSame(PlayerStatus::NORMAL, $bravo->getPlayerStatus());
        $this->assertSame('Normal', $bravo->getPlayerStatusLabel());
        $this->assertSame(2, $bravo->getIpSubmissionCount());
        $this->assertFalse($bravo->isBeingScanned());

        $this->assertSame(2, $charlie->getIpSubmissionCount());
        $this->assertSame('2026-12-16 10:00:00', $charlie->getRequestTime()->format('Y-m-d H:i:s'));

        $this->assertSame('Cheater', $delta->getPlayerStatusLabel());

        $summary = $result->getSummary();
        $this->assertSame(4, $summary->getTotalEntries());
        $this->assertSame(3, $summary->getDistinctIpAddresses());
        $this->assertSame('2026-12-16 09:00:00', $summary->getOldestRequestTime()?->format('Y-m-d H:i:s'));
        $this->assertFalse($result->isTruncated());
        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
    }

    public function testLimitKeepsPositionsAndCountsForWholeQueue(): void
    {
        $page = new PlayerQueueAdminPage(new PlayerQueueAdminService($this->database), 2);
        $result = $page->handle(new AdminRequest(HttpMethod::Get, []));

        $this->assertCount(2, $result->getEntries());
        $this->assertTrue($result->isTruncated());
        $this->assertSame(2, $result->getEntries()[1]->getIpSubmissionCount());
        $this->assertSame(4, $result->getSummary()->getTotalEntries());
    }

    public function testEmptyQueue(): void
    {
        $this->database->exec('DELETE FROM player_queue');

        $result = $this->createPage()->handle(new AdminRequest(HttpMethod::Get, []));

        $this->assertSame([], $result->getEntries());
        $this->assertSame(0, $result->getSummary()->getTotalEntries());
        $this->assertSame(null, $result->getSummary()->getOldestRequestTime());
        $this->assertFalse($result->isTruncated());
    }

    public function testPostRemovesSingleEntry(): void
    {
        $result = $this->createPage()->handle($this->post(PlayerQueueAdminAction::RemoveEntry, ['online_id' => 'Bravo']));

        $this->assertSame('Removed Bravo from the queue.', $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertSame(['Alpha', 'Charlie', 'Delta'], $this->queuedNames());
        $this->assertSame(1, $result->getEntries()[1]->getIpSubmissionCount());
    }

    public function testPostRemovingMissingEntryReportsError(): void
    {
        $result = $this->createPage()->handle($this->post(PlayerQueueAdminAction::RemoveEntry, ['online_id' => 'Zulu']));

        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertSame('Zulu is no longer in the queue.', $result->getErrorMessage());
        $this->assertCount(4, $this->queuedNames());
    }

    public function testPostRejectsInvalidOnlineId(): void
    {
        $result = $this->createPage()->handle(
            $this->post(PlayerQueueAdminAction::RemoveEntry, ['online_id' => str_repeat('a', 17)])
        );

        $this->assertSame('Please provide a valid PSN name to remove.', $result->getErrorMessage());
        $this->assertCount(4, $this->queuedNames());
    }

    public function testPostRemovesAllEntriesFromIpAddress(): void
    {
        $result = $this->createPage()->handle(
            $this->post(PlayerQueueAdminAction::RemoveIpAddress, ['ip_address' => '203.0.113.5'])
        );

        $this->assertSame('Removed 2 entries from 203.0.113.5.', $result->getSuccessMessage());
        $this->assertSame(['Alpha', 'Delta'], $this->queuedNames());
    }

    public function testPostRejectsInvalidIpAddress(): void
    {
        $result = $this->createPage()->handle(
            $this->post(PlayerQueueAdminAction::RemoveIpAddress, ['ip_address' => "203.0.113.5' OR 1=1"])
        );

        $this->assertSame('Please provide a valid IP address to remove.', $result->getErrorMessage());
        $this->assertCount(4, $this->queuedNames());
    }

    public function testPostWithUnknownActionChangesNothing(): void
    {
        $result = $this->createPage()->handle(
            new AdminRequest(HttpMethod::Post, ['action' => 'truncate', 'online_id' => 'Alpha'])
        );

        $this->assertSame('Unknown action.', $result->getErrorMessage());
        $this->assertCount(4, $this->queuedNames());
    }

    public function testGetIgnoresActionParameters(): void
    {
        $result = $this->createPage()->handle(new AdminRequest(
            HttpMethod::Get,
            ['action' => PlayerQueueAdminAction::RemoveEntry->value, 'online_id' => 'Alpha'],
        ));

        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertCount(4, $this->queuedNames());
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
