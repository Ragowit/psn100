<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\IpRateLimitService;
use PSN100\PlayerReportHandler;
use PSN100\PlayerReportRequest;
use PSN100\PlayerReportResult;
use PSN100\PlayerReportService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/TestSession.php';

final class PlayerReportHandlerTest extends MysqlTestCase
{
    private const int ACCOUNT_ID = 7;

    private PlayerReportHandler $handler;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        TestSession::start();
        $this->handler = new PlayerReportHandler(
            new PlayerReportService($this->database),
            new IpRateLimitService($this->database)
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        TestSession::end();
    }

    public function testNothingIsSaidUntilTheFormHasBeenSent(): void
    {
        $result = $this->handler->handleReportRequest(
            self::ACCOUNT_ID,
            PlayerReportRequest::fromArrays([], ['REMOTE_ADDR' => '192.0.2.1'])
        );

        $this->assertSame([false, false, ''], [$result->hasMessage(), $result->isSuccess(), $result->getMessage()]);
    }

    public function testSavesTheReport(): void
    {
        $result = $this->send('  Impossible dates  ');

        $this->assertSame([true, 'Player reported successfully.'], [$result->isSuccess(), $result->getMessage()]);
        $this->assertSame([[self::ACCOUNT_ID, '192.0.2.1', 'Impossible dates']], $this->fetchReports());
    }

    public function testReportsWithSomethingWrongAreNotSavedAndNotCounted(): void
    {
        $token = CsrfTokenManager::getToken('public');
        $wrong = [
            ['Impossible dates', 'wrong', 'Your session has expired. Please reload the page and try again.'],
            ['   ', $token, 'Please provide an explanation for your report.'],
            [str_repeat('å', 257), $token, 'Explanation must be 256 characters or fewer.'],
        ];

        foreach ([...$wrong, ...$wrong] as [$explanation, $csrfToken, $message]) {
            $result = $this->send($explanation, $csrfToken);

            $this->assertSame([false, $message], [$result->isSuccess(), $result->getMessage()]);
        }

        $this->assertSame([], $this->fetchReports());
        $this->assertTrue($this->send(str_repeat('å', 256))->isSuccess());
    }

    public function testAnAddressCannotReportTooOften(): void
    {
        for ($report = 1; $report <= 5; $report++) {
            (void) $this->send('Impossible dates');
        }

        $result = $this->send('Impossible dates');

        $this->assertSame(
            [false, 'Too many report submissions. Please wait a moment and try again.'],
            [$result->isSuccess(), $result->getMessage()]
        );
    }

    private function send(string $explanation, ?string $csrfToken = null): PlayerReportResult
    {
        return $this->handler->handleReportRequest(self::ACCOUNT_ID, PlayerReportRequest::fromArrays(
            ['explanation' => $explanation, '_csrf_token' => $csrfToken ?? CsrfTokenManager::getToken('public')],
            ['REMOTE_ADDR' => '192.0.2.1']
        ));
    }

    /**
     * @return list<array{int, string, string}>
     */
    private function fetchReports(): array
    {
        return $this->database
            ->query('SELECT account_id, ip_address, explanation FROM player_report')
            ->fetchAll(PDO::FETCH_NUM);
    }
}
