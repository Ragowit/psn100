<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbGameInfoService;
use PSN100\Igdb\IgdbGameParser;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbStoreLink;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/IgdbTestDatabase.php';

final class IgdbStoreLinkTest extends TestCase
{
    public function testKeepsOnlyStorePagesAndDropsQueryAndFragment(): void
    {
        $this->assertSame(
            'https://store.playstation.com/concept/10002456',
            IgdbStoreLink::normalize(' https://store.playstation.com/en-us/concept/10002456/ ')
        );
        $this->assertSame(
            'https://store.playstation.com/product/UP9000-PPSA01325_00-ASTROBOT00000000',
            IgdbStoreLink::normalize('http://STORE.playstation.com/en-us/product/UP9000-PPSA01325_00-ASTROBOT00000000?x=1#a')
        );

        foreach (
            [
                'https://store.playstation.com/',
                'https://store.playstation.com',
                'https://store.playstation.com/en-us',
                'https://store.playstation.com/sv-se/',
                'https://store.playstation.com/#!/en-us/games/x',
                'https://store.playstation.com.evil.example/en-us/concept/1',
                'https://evil.example/store.playstation.com/en-us/concept/1',
                'https://store.playstation.com:8443/en-us/concept/1',
                'https://user@store.playstation.com/en-us/concept/1',
                'ftp://store.playstation.com/en-us/concept/1',
                'javascript:alert(1)',
                'https://store.playstation.com/en-us/"><script>',
                'https://store.playstation.com/' . str_repeat('a', 300),
                'not a url',
            ] as $url
        ) {
            $this->assertSame(null, IgdbStoreLink::normalize($url), $url);
        }
    }

    public function testPrefersWebsiteThenStoreEntryInIdOrder(): void
    {
        $this->assertSame(
            'https://store.playstation.com/concept/10000253',
            IgdbStoreLink::playStationStoreUrl(IgdbTestDatabase::apiGameRow(1))
        );

        $this->assertSame(
            'https://store.playstation.com/product/first',
            IgdbStoreLink::playStationStoreUrl([
                'websites' => [
                    ['id' => 1, 'type' => 23, 'url' => 'https://evil.example/x'],
                    ['id' => 2, 'type' => 1, 'url' => 'https://store.playstation.com/en-us/product/official'],
                ],
                'external_games' => [
                    ['id' => 9, 'external_game_source' => 36, 'url' => 'https://store.playstation.com/en-us/product/second'],
                    ['id' => 3, 'external_game_source' => 36, 'url' => 'https://store.playstation.com/product/first'],
                    ['id' => 1, 'external_game_source' => 1, 'url' => 'https://store.playstation.com/en-us/product/steam'],
                ],
            ])
        );

        $this->assertSame(null, IgdbStoreLink::playStationStoreUrl(['websites' => 'x', 'external_games' => [['url' => 5]]]));
    }

    public function testBorrowsTheStorePageOfABundleWhenTheGameHasNone(): void
    {
        $bundles = [
            ['id' => 900, 'websites' => [['id' => 1, 'type' => 23, 'url' => 'https://store.playstation.com/en-us/concept/later']]],
            ['id' => 23954, 'websites' => [['id' => 2, 'type' => 1, 'url' => 'https://example.com/official']]],
            ['id' => 50, 'external_games' => [
                ['id' => 3, 'external_game_source' => 36, 'url' => 'https://store.playstation.com/en-us/concept/ezio'],
            ]],
            'not a bundle',
        ];

        $this->assertSame(
            'https://store.playstation.com/concept/ezio',
            IgdbStoreLink::playStationStoreUrl(['bundles' => $bundles]),
            'Lowest bundle id with a store page wins.'
        );
        $this->assertSame(
            'https://store.playstation.com/concept/own',
            IgdbStoreLink::playStationStoreUrl([
                'websites' => [['id' => 1, 'type' => 23, 'url' => 'https://store.playstation.com/concept/own']],
                'bundles' => $bundles,
            ]),
            'The game\'s own store page wins over a bundle\'s.'
        );
        $this->assertSame(null, IgdbStoreLink::playStationStoreUrl(['bundles' => [$bundles[1]]]));
        $this->assertSame(null, IgdbStoreLink::playStationStoreUrl(['bundles' => 'x']));
        $this->assertStringContainsString('bundles.websites.url', IgdbStoreLink::FIELDS);
    }

    public function testIsStoredAndShownForTheLinkedList(): void
    {
        $database = IgdbTestDatabase::create();
        IgdbTestDatabase::addMergeTable($database);
        $repository = new IgdbGameRepository($database);
        $repository->save(new IgdbGameParser()->parse(IgdbTestDatabase::apiGameRow(7334)));
        new IgdbLinkRepository($database)->save('NPWR07897_00', 7334, IgdbLinkSource::Admin);

        $info = new IgdbGameInfoService($database)->findForTrophyTitle('NPWR07897_00', null, 'PS4');
        $this->assertSame('https://store.playstation.com/concept/10000253', $info?->playStationStoreUrl);

        // A value that is not a store page never reaches the page, even if it is in the database.
        $database->exec("UPDATE igdb_game SET playstation_store_url = 'https://evil.example/x'");
        $info = new IgdbGameInfoService($database)->findForTrophyTitle('NPWR07897_00', null, 'PS4');
        $this->assertSame(null, $info?->playStationStoreUrl);

        $row = IgdbTestDatabase::apiGameRow(7334);
        unset($row['websites'], $row['external_games']);
        $repository->save(new IgdbGameParser()->parse($row));
        $info = new IgdbGameInfoService($database)->findForTrophyTitle('NPWR07897_00', null, 'PS4');
        $this->assertSame(null, $info?->playStationStoreUrl);
    }
}
