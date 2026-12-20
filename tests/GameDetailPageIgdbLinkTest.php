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

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class GameDetailPageIgdbLinkTest extends TestCase
{
    private PDO $database;

    private IgdbLinkRepository $links;

    private GameDetailPage $page;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->database->exec(
            'CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, name TEXT NOT NULL, '
            . 'icon_url TEXT NOT NULL, platform TEXT NOT NULL, set_version TEXT NOT NULL)'
        );
        $this->database->exec(
            'CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, message TEXT NOT NULL, '
            . 'region TEXT NULL, psnprofiles_id TEXT NULL, status INTEGER NOT NULL DEFAULT 0, obsolete_ids TEXT NULL)'
        );
        $this->database->exec(
            "INSERT INTO trophy_title VALUES (5, 'NPWR07897_00', 'Bloodborne', 'x.png', 'PS4', '01.00')"
        );
        $this->database->exec("INSERT INTO trophy_title_meta (np_communication_id, message) VALUES ('NPWR07897_00', '')");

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
