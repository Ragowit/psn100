<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * Which pictures the pages show, in which size and when.
 */
final class PagePicturesTest extends MysqlTestCase
{
    private const string PLAYER = '/thumbnail/avatar/a1.png lazy';

    private const string FLAG = '/img/country/se.svg lazy';

    private const string GAME = '/thumbnail/title/b2.png lazy';

    private const string TROPHY = '/thumbnail/trophy/d4.png lazy';

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture->addGame(
            'NPWR00001_00',
            ['id' => 1, 'name' => 'Race', 'icon_url' => 'b2.png', 'platform' => 'PS4', 'bronze' => 1],
            ['owners' => 1, 'recent_players' => 1]
        );
        foreach (['default' => 'b2.png', '001' => 'c3.png'] as $groupId => $icon) {
            $this->fixture->insert('trophy_group', [
                'np_communication_id' => 'NPWR00001_00',
                'group_id' => $groupId,
                'name' => "Group {$groupId}",
                'icon_url' => $icon,
            ]);
        }
        $this->fixture->addTrophy('NPWR00001_00', 'default', 0, 'bronze', ['icon_url' => 'd4.png']);
        $this->fixture->addPlayer('1', [
            'online_id' => 'Racer',
            'avatar_url' => 'a1.png',
            'last_updated_date' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->fixture->insert('player_ranking', ['account_id' => '1']);
        $this->fixture->addProgress('NPWR00001_00', '1', ['bronze' => 1, 'progress' => 100]);
        $this->fixture->earn('NPWR00001_00', '1', [0 => '2026-01-01 00:00:00']);
    }

    public function testTheListsShowSmallPicturesWhenTheyAreNeeded(): void
    {
        $header = ['/thumbnail/avatar/a1.png', '/img/country/se.svg'];
        $expected = [
            '/' => ['/img/title/b2.png high', '/img/group/c3.png lazy', self::GAME],
            '/game' => ['/img/title/b2.png high'],
            '/game/1' => [
                '/img/title/b2.png',
                '/thumbnail/group/b2.png lazy',
                self::TROPHY,
                '/thumbnail/group/c3.png lazy',
            ],
            '/game-leaderboard/1' => ['/img/title/b2.png', self::PLAYER, self::FLAG],
            '/trophy' => [self::GAME, self::TROPHY],
            '/trophy/' . $this->fixture->trophyId('NPWR00001_00', 0) => [
                '/img/title/b2.png high',
                '/thumbnail/trophy/d4.png high',
                self::PLAYER,
                self::PLAYER,
            ],
            '/leaderboard/trophy' => [self::PLAYER, self::FLAG],
            '/player/Racer' => [...$header, self::GAME],
            '/player/Racer/log' => [...$header, self::GAME, self::TROPHY],
            '/avatar' => [self::PLAYER],
            '/about' => [self::PLAYER, self::FLAG],
        ];

        foreach ($expected as $address => $pictures) {
            $actual = array_map(
                static fn (Dom\Element $image): string => trim(
                    "{$image->getAttribute('src')} {$image->getAttribute('loading')}"
                        . $image->getAttribute('fetchpriority')
                ),
                self::findPictures($address)
            );

            $this->assertSame([$address => $pictures], [$address => $actual]);
        }
    }

    public function testTheRowsAreAsHighBeforeTheirPicturesAreThere(): void
    {
        $expected = [
            '/trophy' => ['width: 10rem; aspect-ratio: auto 320 / 176;', 'width: 5rem; aspect-ratio: auto 1;'],
            '/player/Racer' => [null, null, 'aspect-ratio: auto 320 / 176;'],
        ];

        foreach ($expected as $address => $styles) {
            $this->assertSame($styles, array_map(
                static fn (Dom\Element $image): ?string => str_contains((string) $image->getAttribute('src'), 'country')
                    ? null
                    : $image->getAttribute('style'),
                self::findPictures($address)
            ));
        }
    }

    /**
     * @return list<Dom\Element> the pictures of games, trophies, players and countries
     */
    private static function findPictures(string $address): array
    {
        $page = Dom\HTMLDocument::createFromString(PageProcess::visit($address), LIBXML_NOERROR);

        return array_values(array_filter(
            iterator_to_array($page->querySelectorAll('main img')),
            static fn (Dom\Element $image): bool => dirname((string) $image->getAttribute('src')) !== '/img'
        ));
    }
}
