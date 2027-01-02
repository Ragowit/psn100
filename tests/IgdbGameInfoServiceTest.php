<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbGameInfoService;
use PSN100\Igdb\IgdbGameParser;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;

require_once __DIR__ . '/IgdbApiGame.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class IgdbGameInfoServiceTest extends MysqlTestCase
{
    private IgdbGameInfoService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new IgdbGameInfoService($this->database);
        new IgdbGameRepository($this->database)->save(new IgdbGameParser()->parse(IgdbApiGame::row(7334)));
        $this->addLinkedGame('NPWR07897_00', 7334);
    }

    public function testReturnsNullWithoutLink(): void
    {
        $this->assertSame(null, $this->service->findForTrophyTitle('NPWR00000_00', null, 'PS4'));
    }

    public function testReturnsNullWhenLinkedGameIsNotFetchedYet(): void
    {
        $this->addLinkedGame('NPWR00001_00', 1);

        $this->assertSame(null, $this->service->findForTrophyTitle('NPWR00001_00', null, 'PS4'));
    }

    public function testGroupsAreInDisplayOrder(): void
    {
        $info = $this->service->findForTrophyTitle('NPWR07897_00', null, 'PS4');

        $this->assertSame('Bloodborne', $info?->name);
        $this->assertSame('https://www.igdb.com/games/bloodborne', $info?->url);
        $this->assertSame(
            ['Genres', 'Developers', 'Publishers', 'Game modes', 'Themes', 'Player perspectives', 'Series', 'Franchises', 'Age ratings', 'Audio languages', 'Subtitle languages', 'Interface languages'],
            array_map(static fn($group): string => $group->label, $info->groups ?? [])
        );
        $this->assertSame(['Role-playing (RPG)', 'Adventure'], array_column($info?->groups[0]->entries, 'name'));
        $this->assertSame(['FromSoftware', 'Japan Studio'], array_column($info?->groups[1]->entries, 'name'));
    }

    public function testShowsPlatformDateOnlyWhenItDiffersFromFirstRelease(): void
    {
        $ps4 = $this->service->findForTrophyTitle('NPWR07897_00', null, 'PS4');
        $this->assertSame('2015-03-24', $ps4?->firstReleaseDate?->format('Y-m-d'));
        $this->assertSame([], $ps4?->platformReleaseDates);

        $ps5 = $this->service->findForTrophyTitle('NPWR07897_00', null, 'PS4,PS5');
        $this->assertCount(1, $ps5->platformReleaseDates ?? []);
        $this->assertSame('PS5', $ps5?->platformReleaseDates[0]->platform);
        $this->assertSame('2020-11-12', $ps5?->platformReleaseDates[0]->date->format('Y-m-d'));
    }

    public function testVrListFallsBackToConsoleDate(): void
    {
        $info = $this->service->findForTrophyTitle('NPWR07897_00', null, 'PSVR2');

        $this->assertSame('PSVR2', $info?->platformReleaseDates[0]->platform);
        $this->assertSame('2020-11-12', $info?->platformReleaseDates[0]->date->format('Y-m-d'));
    }

    public function testUsesMergedParentLinkWhenListHasNone(): void
    {
        $info = $this->service->findForTrophyTitle('NPWR99999_00', 'NPWR07897_00', 'PS4');

        $this->assertSame('Bloodborne', $info?->name);
    }

    public function testMergedListUsesEarliestDateAmongItsChildrensGames(): void
    {
        // Assassin's Creed II: the merged list is linked to a 2016 game, its PS3 child to the 2009 original.
        foreach ([127 => '2009-11-17', 221822 => '2016-11-15', 5 => null] as $id => $releaseDate) {
            $this->fixture->insert('igdb_game', ['id' => $id, 'first_release_date' => $releaseDate]);
        }
        $this->addLinkedGame('MERGE_010019', 221822);
        $this->addLinkedGame('NPWR00894_00', 127, 'MERGE_010019');
        $this->addLinkedGame('NPWR11435_00', 221822, 'MERGE_010019');
        $this->addLinkedGame('NPWR00002_00', 5, 'NPWR07897_00');

        $merged = $this->service->findForTrophyTitle('MERGE_010019', null, 'PS3,PS4');
        $this->assertSame('2009-11-17', $merged?->firstReleaseDate?->format('Y-m-d'));
        $this->assertSame(
            '2016-11-15',
            $this->service->findForTrophyTitle('NPWR11435_00', 'MERGE_010019', 'PS4')?->firstReleaseDate?->format('Y-m-d'),
            'A child keeps its own date.'
        );
        $this->assertSame(
            '2015-03-24',
            $this->service->findForTrophyTitle('NPWR07897_00', null, 'PS4')?->firstReleaseDate?->format('Y-m-d'),
            'A later or undated child never moves the date.'
        );
    }

    private function addLinkedGame(string $npCommunicationId, int $igdbGameId, ?string $mergedInto = null): void
    {
        $this->fixture->addGame($npCommunicationId, meta: ['parent_np_communication_id' => $mergedInto]);
        new IgdbLinkRepository($this->database)->save($npCommunicationId, $igdbGameId, IgdbLinkSource::Admin);
    }
}
