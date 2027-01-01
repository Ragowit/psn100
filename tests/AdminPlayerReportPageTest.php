<?php

declare(strict_types=1);

use PSN100\Admin\PlayerReportAdminPage;
use PSN100\Admin\PlayerReportAdminService;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminPlayerReportPageTest extends MysqlTestCase
{
    private PlayerReportAdminPage $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addPlayer('1', ['online_id' => 'ExampleUser']);
        $this->fixture->insert('player_report', ['report_id' => 5, 'account_id' => 1, 'explanation' => 'Cheating']);
        $this->page = new PlayerReportAdminPage(new PlayerReportAdminService($this->database));
    }

    public function testDeletesAReportThatIsPosted(): void
    {
        $result = $this->page->handle(['delete_id' => '5'], 'POST');

        $this->assertSame('Report 5 deleted successfully.', $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertSame([], $result->getReportedPlayers());
    }

    public function testAnAddressDeletesNothing(): void
    {
        $result = $this->page->handle(['delete_id' => '5'], 'GET');

        $this->assertSame(null, $result->getSuccessMessage());
        $this->assertSame(null, $result->getErrorMessage());
        $this->assertCount(1, $result->getReportedPlayers());
    }
}
