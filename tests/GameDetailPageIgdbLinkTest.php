<?php

declare(strict_types=1);

use PSN100\Admin\GameDetailAction;
use PSN100\Admin\GameDetailPage;
use PSN100\Admin\GameDetailService;
use PSN100\GameStatusService;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbLinkSource;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameDetailPageIgdbLinkTest extends MysqlTestCase
{
    private IgdbLinkRepository $links;

    private GameDetailPage $page;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR07897_00', ['id' => 5, 'name' => 'Bloodborne']);
        $this->links = new IgdbLinkRepository($this->database);
        $this->page = new GameDetailPage(
            new GameDetailService($this->database),
            new GameStatusService($this->database),
            igdbLinkManager: IgdbLinkManager::create($this->database),
        );
    }

    public function testSavesAdminLink(): void
    {
        $result = $this->post(['igdb_id' => ' 7334 ']);

        $this->assertSame(null, $result->getErrorMessage());
        $this->assertStringContainsString('linked to IGDB ID 7334', (string) $result->getSuccessMessage());
        $link = $this->links->find('NPWR07897_00');
        $this->assertSame(7334, $link?->igdbGameId);
        $this->assertSame(IgdbLinkSource::Admin, $link?->source);
    }

    public function testAdminOverridesAutomaticLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Automatic);

        $this->post(['igdb_id' => '7334']);

        $this->assertSame(IgdbLinkSource::Admin, $this->links->find('NPWR07897_00')?->source);
    }

    public function testEmptyValueRemovesLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);

        $result = $this->post(['igdb_id' => '']);

        $this->assertStringContainsString('removed', (string) $result->getSuccessMessage());
        $this->assertSame(null, $this->links->find('NPWR07897_00'));
    }

    public function testRejectsInvalidIdAndKeepsExistingLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);

        $result = $this->post(['igdb_id' => 'bloodborne']);

        $this->assertStringContainsString('positive whole number', (string) $result->getErrorMessage());
        $this->assertSame(7334, $this->links->find('NPWR07897_00')?->igdbGameId);
    }

    public function testReplacingOrRemovingRemembersOldIdAsRejected(): void
    {
        $this->links->save('NPWR07897_00', 1, IgdbLinkSource::Admin);
        $rejections = new IgdbRejectionRepository($this->database);

        $this->post(['igdb_id' => '2']);
        $this->assertTrue($rejections->isRejected('NPWR07897_00', 1));

        $this->post(['igdb_id' => '']);
        $this->assertTrue($rejections->isRejected('NPWR07897_00', 2));

        $this->post(['igdb_id' => '1']);
        $this->assertFalse($rejections->isRejected('NPWR07897_00', 1), 'Linking again lifts the rejection.');
    }

    /**
     * @param array<string, string> $fields
     */
    private function post(array $fields): \PSN100\Admin\GameDetailPageResult
    {
        return $this->page->handle(
            ['REQUEST_METHOD' => 'POST'],
            [],
            ['action' => GameDetailAction::UpdateIgdbLink->value, 'game' => '5', ...$fields]
        );
    }
}
