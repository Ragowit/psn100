<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbGameInfoService;
use PSN100\Igdb\IgdbGameParser;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbGameInfoServiceTest extends TestCase
{
    private PDO $database;

    private IgdbGameInfoService $service;

    protected function setUp(): void
    {
        $this->database = IgdbTestDatabase::create();
        $this->service = new IgdbGameInfoService($this->database);

        new IgdbGameRepository($this->database)->save(
            new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(7334))
        );
        new IgdbLinkRepository($this->database)->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);
    }

    public function testReturnsNullWithoutLink(): void
    {
        $this->assertSame(null, $this->service->findForTrophyTitle('NPWR00000_00', null, 'PS4'));
    }

    public function testReturnsNullWhenLinkedGameIsNotFetchedYet(): void
    {
        new IgdbLinkRepository($this->database)->save('NPWR00001_00', 1, IgdbLinkSource::Admin);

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
        $this->assertSame(['Role-playing (RPG)', 'Adventure'], $info?->groups[0]->values());
        $this->assertSame(['FromSoftware', 'Japan Studio'], $info?->groups[1]->values());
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
}
