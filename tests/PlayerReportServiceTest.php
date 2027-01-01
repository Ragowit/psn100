<?php

declare(strict_types=1);

use PSN100\PlayerReportService;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerReportServiceTest extends MysqlTestCase
{
    private const string IP_ADDRESS = '192.0.2.1';

    private PlayerReportService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlayerReportService($this->database);
    }

    public function testSavesTheReport(): void
    {
        // As long as it can be, with characters that take as much space as they can.
        $explanation = str_repeat('🏆', PlayerReportService::MAX_EXPLANATION_LENGTH);

        $result = $this->service->submitReport(PHP_INT_MAX, self::IP_ADDRESS, $explanation);

        $this->assertSame([true, 'Player reported successfully.'], [$result->isSuccess(), $result->getMessage()]);
        $this->assertSame([[PHP_INT_MAX, self::IP_ADDRESS, $explanation]], $this->fetchReports());
    }

    public function testAnAddressCanOnlyReportAPlayerOnce(): void
    {
        (void) $this->service->submitReport(7, self::IP_ADDRESS, 'First');

        $result = $this->service->submitReport(7, self::IP_ADDRESS, 'Second');

        $this->assertSame([false, "You've already reported this player."], [$result->isSuccess(), $result->getMessage()]);
        $this->assertSame([[7, self::IP_ADDRESS, 'First']], $this->fetchReports());

        $this->assertTrue($this->service->submitReport(7, '192.0.2.2', 'Another')->isSuccess());
        $this->assertTrue($this->service->submitReport(8, self::IP_ADDRESS, 'Another')->isSuccess());
    }

    public function testAnAddressCanOnlyHaveSoManyReportsWaiting(): void
    {
        for ($accountId = 1; $accountId <= 10; $accountId++) {
            $this->assertTrue($this->service->submitReport($accountId, self::IP_ADDRESS, '')->isSuccess());
        }

        $result = $this->service->submitReport(11, self::IP_ADDRESS, '');

        $this->assertSame(
            [false, 'You already have 10 reports waiting to be processed. Please try again later.'],
            [$result->isSuccess(), $result->getMessage()]
        );
        $this->assertCount(10, $this->fetchReports());

        // An admin handles one of them.
        $this->database->exec('DELETE FROM player_report WHERE account_id = 1');
        $this->assertTrue($this->service->submitReport(11, self::IP_ADDRESS, '')->isSuccess());
    }

    public function testTwoReportsFromAnAddressWaitForEachOther(): void
    {
        $first = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $second = MysqlTestDatabase::openSecondConnection();
        $second->exec('SET max_execution_time = 50');
        $hasWaited = false;

        $first->interruptBefore('INSERT INTO player_report', function () use ($second, &$hasWaited): void {
            $this->assertTrue(new PlayerReportService($second)->submitReport(7, '192.0.2.2', 'Another')->isSuccess());

            try {
                (void) new PlayerReportService($second)->submitReport(7, self::IP_ADDRESS, 'Second');
            } catch (PDOException) {
                $hasWaited = true;
            }
        });

        $this->assertTrue(new PlayerReportService($first)->submitReport(7, self::IP_ADDRESS, 'First')->isSuccess());
        $this->assertTrue($hasWaited);
        $this->assertSame(
            "You've already reported this player.",
            new PlayerReportService($second)->submitReport(7, self::IP_ADDRESS, 'Second')->getMessage()
        );
    }

    /**
     * @return list<array{int, string, string}>
     */
    private function fetchReports(): array
    {
        return $this->database
            ->query('SELECT account_id, ip_address, explanation FROM player_report ORDER BY report_id')
            ->fetchAll(PDO::FETCH_NUM);
    }
}
