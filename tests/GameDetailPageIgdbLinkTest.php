<?php

declare(strict_types=1);

use PSN100\Admin\AdminNotice;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\GameDetailPage;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbRejectionRepository;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameDetailPageIgdbLinkTest extends MysqlTestCase
{
    private IgdbLinkRepository $links;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR07897_00', ['id' => 5, 'name' => 'Bloodborne']);
        $this->links = new IgdbLinkRepository($this->database);
    }

    public function testSavesAdminLink(): void
    {
        $notice = $this->post(' 7334 ');

        $this->assertFalse($notice->isError);
        $this->assertStringContainsString('linked to IGDB ID 7334', $notice->text);
        $link = $this->links->find('NPWR07897_00');
        $this->assertSame(7334, $link?->igdbGameId);
        $this->assertSame(IgdbLinkSource::Admin, $link?->source);
    }

    public function testAdminOverridesAutomaticLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Automatic);

        $this->assertStringContainsString('linked to IGDB ID 7334', $this->post('7334')->text);
        $this->assertSame(IgdbLinkSource::Admin, $this->links->find('NPWR07897_00')?->source);
        $this->assertSame('There was nothing to change.', $this->post('7334')->text);
    }

    public function testEmptyValueRemovesLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);

        $this->assertSame('The IGDB link of game 5 is removed.', $this->post('')->text);
        $this->assertSame(null, $this->links->find('NPWR07897_00'));
    }

    public function testRejectsInvalidIdAndKeepsExistingLink(): void
    {
        $this->links->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);

        foreach (['bloodborne', '0', '-1', '12a', '1.5', '4294967296'] as $igdbId) {
            $notice = $this->post($igdbId);

            $this->assertTrue($notice->isError);
            $this->assertSame('Fill in IGDB ID with a number.', $notice->text);
            $this->assertSame(7334, $this->links->find('NPWR07897_00')?->igdbGameId);
        }
    }

    public function testReplacingOrRemovingRemembersOldIdAsRejected(): void
    {
        $this->links->save('NPWR07897_00', 1, IgdbLinkSource::Admin);
        $rejections = new IgdbRejectionRepository($this->database);

        $this->post('2');
        $this->assertTrue($rejections->isRejected('NPWR07897_00', 1));

        $this->post('');
        $this->assertTrue($rejections->isRejected('NPWR07897_00', 2));

        $this->post('1');
        $this->assertFalse($rejections->isRejected('NPWR07897_00', 1), 'Linking again lifts the rejection.');
    }

    public function testRefusesAGameThatDoesNotExist(): void
    {
        $notice = $this->post('7334', '6');

        $this->assertTrue($notice->isError);
        $this->assertSame('There is no such game.', $notice->text);
    }

    private function post(string $igdbId, string $gameId = '5'): AdminNotice
    {
        $request = new AdminRequest('POST', ['task' => 'link', 'game' => $gameId, 'igdb_id' => $igdbId]);

        return GameDetailPage::fromDatabase($this->database)->handle($request, [])->notice
            ?? throw new LogicException('The page says nothing.');
    }
}
