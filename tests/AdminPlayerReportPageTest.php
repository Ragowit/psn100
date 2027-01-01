<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\PlayerReportAdminPage;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminPlayerReportPageTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $this->fixture->addPlayer('1', ['online_id' => 'ExampleUser']);

        foreach ([5 => "<b>Cheating</b>\nAgain", 7 => 'Another one'] as $reportId => $explanation) {
            $this->fixture->insert(
                'player_report',
                ['report_id' => $reportId, 'account_id' => 1, 'ip_address' => "127.0.0.{$reportId}"]
                    + ['explanation' => $explanation]
            );
        }
    }

    public function testListsTheReportsWithAButtonThatDeletesEach(): void
    {
        $html = PageProcess::open('admin/report.php', ['delete_id' => '5'], true);

        $this->assertStringContainsString('<a href="/player/ExampleUser">', $html);
        $this->assertStringContainsString("&lt;b&gt;Cheating&lt;/b&gt;<br />\nAgain", $html);
        $this->assertSame([5, 7], $this->fetchReportIds());

        $html = PageProcess::send('admin/report.php', PageForm::read($html, '.js-report-delete-form button'));

        $this->assertStringContainsString('<div class="alert alert-success" role="alert">Report 5 is deleted.', $html);
        $this->assertFalse(str_contains($html, 'Cheating'));
        $this->assertStringContainsString('Another one', $html);
        $this->assertSame([7], $this->fetchReportIds());
    }

    public function testSaysSoWhenThereIsNoSuchReport(): void
    {
        $page = PlayerReportAdminPage::fromDatabase($this->database);

        foreach (['6', 'x', ''] as $reportId) {
            $result = $page->handle(new AdminRequest('POST', ['delete_id' => $reportId]));

            $this->assertSame('There is no such report. It may already be deleted.', $result->notice?->text);
            $this->assertTrue($result->notice->isError);
            $this->assertCount(2, $result->reportedPlayers);
        }
    }

    /**
     * @return list<int>
     */
    private function fetchReportIds(): array
    {
        return $this->fixture->execute('SELECT report_id FROM player_report ORDER BY report_id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
