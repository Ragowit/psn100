<?php

declare(strict_types=1);

use PSN100\Catalog\CatalogUpdater;
use PSN100\Cron\PlayerEarnedTrophyPersister;
use PSN100\PlayStation\UserTrophy;
use PSN100\TrophyCalculator;

require_once __DIR__ . '/CatalogTestCase.php';

final class CatalogUpdaterTest extends CatalogTestCase
{
    private const string NP = 'NPWR10000_00';

    private const string MERGED_NP = 'MERGE_000001';

    private const string PLAYER = '1000000000000000001';

    private CatalogUpdater $updater;

    private PsnTitleFixture $sony;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->updater = $this->createUpdater($this->database);
        $this->sony = new PsnTitleFixture(self::NP, ['default' => ['platinum', 'gold'], '001' => ['bronze']]);
    }

    public function testANewTitleIsSavedWithEverythingThatBelongsToIt(): void
    {
        $this->sony->groups['trophyTitleName'] = 'Example Game Trophy Set';
        $this->sony->groups['trophyTitlePlatform'] = 'PS5,PSPC';
        $this->sony->trophies['trophies'][1] = [
            ...$this->sony->trophies['trophies'][1],
            'trophyHidden' => true,
            'trophyProgressTargetValue' => '250',
            'trophyRewardName' => 'Avatar',
            'trophyRewardImageUrl' => $this->sony->iconUrl('reward'),
        ];

        $update = $this->updater->update($this->sony->read());

        $this->assertTrue($update->isNewTitle());
        $this->assertSame(
            [['Example Game', 'A game for the tests.', $this->pictureOf('title'), 'PS5,PC', '01.00', 0, '']],
            $this->rows(
                'SELECT tt.name, tt.detail, tt.icon_url, tt.platform, tt.set_version, ttm.status, ttm.message
                FROM trophy_title tt JOIN trophy_title_meta ttm USING (np_communication_id)'
            )
        );
        $this->assertSame(
            [
                ['001', 'Group 001', '', $this->pictureOf('group-001')],
                ['default', 'Group default', '', $this->pictureOf('group-default')],
            ],
            $this->rows('SELECT group_id, name, detail, icon_url FROM trophy_group ORDER BY group_id')
        );
        $this->assertSame(
            [
                [0, 'default', 0, 'platinum', 'Trophy 0', 'Do number 0.', $this->pictureOf('trophy-0'), null, null,
                    null, 'NONE'],
                [1, 'default', 1, 'gold', 'Trophy 1', 'Do number 1.', $this->pictureOf('trophy-1'), 250, 'Avatar',
                    $this->pictureOf('reward'), 'NONE'],
                [2, '001', 0, 'bronze', 'Trophy 2', 'Do number 2.', $this->pictureOf('trophy-2'), null, null, null,
                    'NONE'],
            ],
            $this->rows(
                'SELECT t.order_id, t.group_id, t.hidden, t.type, t.name, t.detail, t.icon_url,
                    t.progress_target_value, t.reward_name, t.reward_image_url, tm.rarity_name
                FROM trophy t JOIN trophy_meta tm ON tm.trophy_id = t.id ORDER BY t.order_id'
            )
        );
        $this->assertSame([[1, 2, 3]], $this->historyCounts());
        $this->assertSame(['GAME_HISTORY_SNAPSHOT', 'GAME_VERSION'], $this->changelog());
        $this->assertSame(
            [
                'SET VERSION for Example Game Trophy Set. NPWR10000_00, default, Group default',
                'SET VERSION for Example Game Trophy Set. NPWR10000_00, 001, Group 001',
                sprintf(
                    'Recorded new trophy_title_history entry %d for trophy_title.id %d',
                    $this->fixture->fetchValue('SELECT id FROM trophy_title_history'),
                    $this->fixture->fetchValue('SELECT id FROM trophy_title')
                ),
            ],
            $this->log()
        );
        $this->assertCount(7, $this->images->files());
        $this->assertSame([], $this->pictureProblems);
    }

    public function testANewTitleIsNamedAsTheOtherGamesAre(): void
    {
        $this->fixture->addGame('NPWR00001_00', ['name' => 'Hot Wheels: Infinite Rush']);
        $this->sony->groups['trophyTitleName'] = 'HOT WHEELS™ LET’S RACE Trophies';
        $this->save($this->sony);
        $this->fixture->addGame('NPWR00002_00', ['name' => 'Hot Wheels: Monster Trucks']);
        $this->fixture->execute('UPDATE trophy_title SET name = ? WHERE np_communication_id = ?', ['Race', self::NP]);
        $sony = new PsnTitleFixture('NPWR10001_00');
        $sony->groups['trophyTitleName'] = 'HOT WHEELS™ LET’S RACE Trophies';

        $this->updater->update($sony->read());
        $this->updater->update($this->sony->read());

        $this->assertSame(
            [
                ['Hot Wheels: Infinite Rush'],
                ['Race'],
                ['Hot Wheels: Monster Trucks'],
                ['Hot Wheels: Let\'s Race'],
            ],
            $this->rows('SELECT name FROM trophy_title ORDER BY id')
        );
    }

    public function testATitleThatIsUpToDateIsLeftAlone(): void
    {
        $this->save($this->sony);

        $update = $this->updater->update($this->sony->read());

        $this->assertTrue($update->isEmpty());
        $this->assertFalse($update->isNewTitle());
        $this->assertSame([], $this->pictureServer->urls);
        $this->assertSame([], $this->log());
        $this->assertSame([], $this->changelog());
        $this->assertSame([[1, 2, 3]], $this->historyCounts());
    }

    public function testAScanKeepsWhatAPersonHasCorrected(): void
    {
        $this->save($this->sony);
        $this->database->exec("UPDATE trophy_title SET name = 'Corrected', platform = 'PS4,PSVR'");
        $this->sony->setVersion('01.10');
        $this->sony->groups['trophyTitleName'] = 'Another Name';
        $this->sony->groups['trophyTitlePlatform'] = 'PS4,PS5';

        $this->updater->update($this->sony->read());

        $this->assertSame(
            [['Corrected', 'PS4,PSVR', '01.10']],
            $this->rows('SELECT name, platform, set_version FROM trophy_title')
        );
    }

    public function testAnOlderVersionDoesNotTakeOver(): void
    {
        $this->sony->setVersion('01.10');
        $this->save($this->sony);
        $this->sony->setVersion('01.9');
        $this->sony->groups['trophyTitleDetail'] = 'An older detail.';

        $this->assertTrue($this->updater->update($this->sony->read())->isEmpty());

        // A person who asks for a rescan wants what Sony has now. The version still never goes back.
        $this->updater->refresh($this->sony->read(), static fn () => null);

        $this->assertSame(
            [['An older detail.', '01.10']],
            $this->rows('SELECT detail, set_version FROM trophy_title')
        );
    }

    public function testACorrectionWithoutANewVersionIsSavedInTheHistory(): void
    {
        $this->save($this->sony);
        $this->sony->trophies['trophies'][2]['trophyDetail'] = 'Do number 2 twice.';

        $update = $this->updater->update($this->sony->read());

        $this->assertSame([2 => ['detail' => 'Do number 2 twice.']], $update->trophies);
        $this->assertSame([[1, 2, 3], [1, 2, 3]], $this->historyCounts());
        $this->assertSame(['GAME_HISTORY_SNAPSHOT'], $this->changelog());
        $this->assertSame('Do number 2 twice.', $this->fixture->fetchValue(
            'SELECT detail FROM trophy_history WHERE order_id = 2 ORDER BY title_history_id DESC LIMIT 1'
        ));
    }

    public function testAChangeThatTheHistoryDoesNotShowLeavesNoTrace(): void
    {
        $this->save($this->sony);
        $this->sony->trophies['trophies'][0]['trophyHidden'] = true;
        $this->sony->trophies['trophies'][0]['trophyRewardName'] = 'Avatar';

        $this->assertFalse($this->updater->update($this->sony->read())->isEmpty());

        $this->assertSame([[1, 'Avatar']], $this->rows('SELECT hidden, reward_name FROM trophy WHERE order_id = 0'));
        $this->assertSame([[1, 2, 3]], $this->historyCounts());
        $this->assertSame([], $this->changelog());
        $this->assertSame([], $this->log());
    }

    public function testNewTrophiesAreAnnounced(): void
    {
        $this->save($this->sony);
        $this->sony->setVersion('02.00');
        $this->sony->addGroup('002', ['silver', 'silver']);

        $this->updater->update($this->sony->read());

        $this->assertSame('SET VERSION for Example Game. NPWR10000_00, 002, Group 002', $this->log()[0]);
        $this->assertCount(2, $this->log());
        $this->assertSame(['GAME_HISTORY_SNAPSHOT', 'GAME_VERSION'], $this->changelog());
        $this->assertSame(5, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_meta'));

        // In a merged game a person has to put them in their place, so the log says it in another way.
        $this->database->exec('UPDATE trophy_title_meta SET status = 2');
        $this->clearTraces();
        $this->sony->trophies['trophies'][] = [
            ...$this->sony->trophies['trophies'][4],
            'trophyId' => 5,
        ];
        $this->updater->update($this->sony->read());

        $this->assertSame('New trophies added for Example Game. NPWR10000_00, 002, Group 002', $this->log()[0]);
    }

    public function testATrophyCanMoveToAnotherGroup(): void
    {
        $this->save($this->sony);
        $this->sony->trophies['trophies'][1]['trophyGroupId'] = '001';

        $this->updater->update($this->sony->read());

        $this->assertSame(
            [['default'], ['001'], ['001']],
            $this->rows('SELECT group_id FROM trophy ORDER BY order_id')
        );
        $this->assertSame([[1, 2, 3], [1, 2, 3]], $this->historyCounts());

        // It used to look new in every scan, so its picture was downloaded every time.
        $this->pictureServer->takeUrls();
        $this->assertTrue($this->updater->update($this->sony->read())->isEmpty());
        $this->assertSame([], $this->pictureServer->urls);
    }

    public function testATrophyThatMovesToAnotherGroupStaysMerged(): void
    {
        $this->save($this->sony);
        $this->fixture->addTitle(self::MERGED_NP, ['default' => ['platinum', 'gold'], '001' => ['bronze']]);
        $this->fixture->addMerge(self::NP, self::MERGED_NP);
        $this->fixture->addPlayer(self::PLAYER);
        $this->sony->trophies['trophies'][1]['trophyGroupId'] = '001';

        $this->updater->update($this->sony->read());
        new PlayerEarnedTrophyPersister($this->database)->persistTrophies(
            self::NP,
            self::PLAYER,
            [new UserTrophy(1, true, '', '2020-01-01 10:00:00')]
        );

        $this->assertSame(
            [1 => ['2020-01-01 10:00:00', null, 1]],
            $this->fixture->fetchTrophies(self::MERGED_NP, self::PLAYER)
        );
    }

    public function testANewVersionFetchesEveryPictureAgain(): void
    {
        $this->save($this->sony);
        $this->pictureServer->contents[$this->sony->iconUrl('trophy-2')] = FakePictureServer::picture('new look');
        $this->assertTrue($this->updater->update($this->sony->read())->isEmpty());

        $this->sony->setVersion('01.01');
        $update = $this->updater->update($this->sony->read());

        // The trophy has nothing else that is new, and its picture used to be forgotten because of that.
        $this->assertSame([2 => ['icon_url' => FakePictureServer::filename('new look')]], $update->trophies);
        $this->assertSame(
            FakePictureServer::filename('new look'),
            $this->fixture->fetchValue('SELECT icon_url FROM trophy WHERE order_id = 2')
        );
        $this->assertCount(6, $this->pictureServer->urls);
    }

    public function testOnlyThePicturesOfAChangedGroupAreFetchedAgain(): void
    {
        $this->save($this->sony);
        $this->sony->groups['trophyGroups'][1]['trophyGroupName'] = 'Expansion';

        $this->updater->update($this->sony->read());

        $this->assertSame(
            [$this->sony->iconUrl('group-001'), $this->sony->iconUrl('trophy-2')],
            $this->pictureServer->urls
        );
        $this->assertSame([['Expansion']], $this->rows("SELECT name FROM trophy_group WHERE group_id = '001'"));
    }

    public function testAPictureThatCanNotBeDownloadedIsTriedAgainLater(): void
    {
        $url = $this->sony->iconUrl('trophy-1');
        $this->pictureServer->contents[$url] = null;
        $this->save($this->sony);

        $this->assertSame(
            ['Unable to download trophy icon for "Trophy 1" (NPWR10000_00/default/1) from "' . $url . '".'],
            $this->pictureProblems
        );
        $this->assertSame([['.png']], $this->rows('SELECT icon_url FROM trophy WHERE order_id = 1'));

        // One line in the log is enough, however many players have the title.
        $this->assertTrue($this->updater->update($this->sony->read())->isEmpty());
        $this->assertSame([$url], $this->pictureServer->takeUrls());
        $this->assertCount(1, $this->pictureProblems);

        unset($this->pictureServer->contents[$url]);
        $this->updater->update($this->sony->read());
        $this->assertSame(
            [[$this->pictureOf('trophy-1')]],
            $this->rows('SELECT icon_url FROM trophy WHERE order_id = 1')
        );
    }

    public function testATitleIsOnlyVerifiedWhenNothingIsMissing(): void
    {
        $isVerified = fn (): array => $this->rows('SELECT verified_at IS NOT NULL FROM trophy_title');
        $this->save($this->sony);
        $this->assertSame([[1]], $isVerified(), 'a new title');

        // It was complete a moment ago, but the scans have to come back for what is missing now.
        $this->sony->addGroup('002', ['silver']);
        $url = $this->sony->iconUrl('trophy-3');
        $this->pictureServer->contents[$url] = null;
        $this->save($this->sony);
        $this->assertSame([[0]], $isVerified(), 'without a picture');

        unset($this->pictureServer->contents[$url]);
        $this->save($this->sony);
        $this->assertSame([[1]], $isVerified(), 'when the picture is there');

        $incomplete = clone $this->sony;
        $incomplete->addGroup('003', []);
        $this->save($incomplete);
        $this->assertSame([[0]], $isVerified(), 'with a group that has no trophies yet');

        $this->save($this->sony);
        $this->assertSame([[1]], $isVerified(), 'when an update has changed nothing');

        $this->database->exec('UPDATE trophy_title SET verified_at = NULL');
        $this->updater->refresh($this->sony->read(), static function (): void {
        });
        $this->assertSame([[1]], $isVerified(), 'after a rescan');
    }

    public function testAnotherTrophyTypeGivesTheTitleAndItsPlayersNewTotals(): void
    {
        $this->save($this->sony);
        $this->fixture->addPlayer(self::PLAYER);
        $this->fixture->earn(self::NP, self::PLAYER, [1 => '2026-01-01 00:00:00', 2 => '2026-01-02 00:00:00']);
        new TrophyCalculator($this->database)->recalculatePlayers(self::NP, [self::PLAYER => '2026-01-02 00:00:00']);
        $this->sony->trophies['trophies'][2]['trophyType'] = 'silver';

        $this->updater->update($this->sony->read());

        $this->assertSame(
            [[0, 1, 1, 1]],
            $this->rows('SELECT bronze, silver, gold, platinum FROM trophy_title')
        );
        $this->assertSame(
            [[0, 1, 1, 0]],
            $this->rows('SELECT bronze, silver, gold, platinum FROM trophy_title_player')
        );
    }

    public function testMissingRowsForOwnersAndRarityAreAdded(): void
    {
        $this->save($this->sony);
        $this->database->exec('DELETE FROM trophy_title_meta');
        $this->database->exec('DELETE FROM trophy_meta');

        $this->assertTrue($this->updater->update($this->sony->read())->isEmpty());

        $this->assertSame(1, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_title_meta'));
        $this->assertSame(3, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_meta'));
        $this->assertSame([], $this->pictureServer->urls);
        $this->assertSame([], $this->changelog());
    }

    public function testNothingIsSavedWhenAPartOfItFails(): void
    {
        $this->sony->addGroup('too long for the column', ['bronze']);

        try {
            $this->updater->update($this->sony->read());
            $this->fail('Expected the database to refuse the group.');
        } catch (PDOException $exception) {
            $this->assertSame(1406, $exception->errorInfo[1]);
        }

        $this->assertFalse($this->database->inTransaction());
        foreach (['trophy_title', 'trophy_title_meta', 'trophy_group', 'trophy', 'log', 'psn100_change'] as $table) {
            $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM ' . $table), $table);
        }
    }

    public function testATitleThatAnotherWorkerSavesMeanwhileIsNotNewAnyMore(): void
    {
        $title = $this->sony->read();
        $other = $this->createUpdater(MysqlTestDatabase::openSecondConnection());

        $update = $this->updater->refresh($title, $this->once(
            fn () => $this->assertTrue($other->update($title)->isNewTitle())
        ));

        $this->assertFalse($update->isNewTitle());
        $this->assertTrue($update->isEmpty());
        $this->assertSame([[1, 2, 3]], $this->historyCounts());
        $this->assertSame(['GAME_HISTORY_SNAPSHOT', 'GAME_VERSION'], $this->changelog());
        $this->assertCount(3, $this->log());
    }

    public function testAnUpdateFromAnotherWorkerIsNotOverwritten(): void
    {
        $this->save($this->sony);
        $title = $this->sony->read();
        $this->sony->setVersion('02.00');
        $this->sony->addGroup('002', ['silver']);
        $newerTitle = $this->sony->read();
        $other = $this->createUpdater(MysqlTestDatabase::openSecondConnection());

        $update = $this->updater->refresh($title, $this->once(static fn () => $other->update($newerTitle)));

        $this->assertTrue($update->isEmpty());
        $this->assertSame([['02.00']], $this->rows('SELECT set_version FROM trophy_title'));
        $this->assertSame([[1, 2, 3], [1, 3, 4]], $this->historyCounts());
    }

    public function testAnAnswerOnlyVerifiesWhatItCanTellAbout(): void
    {
        $verifiedAt = fn (): mixed => $this->fixture->fetchValue('SELECT verified_at FROM trophy_title');
        $other = $this->createUpdater(MysqlTestDatabase::openSecondConnection());
        $this->save($this->sony);
        $title = $this->sony->read();

        // A rescan takes a while. When it is done, there is a trophy without a picture that it knows nothing about.
        $this->sony->addGroup('002', ['silver']);
        $this->pictureServer->contents[$this->sony->iconUrl('trophy-3')] = null;
        $this->updater->refresh($title, $this->once(fn () => $other->update($this->sony->read())));
        $this->assertSame(null, $verifiedAt(), 'a trophy without a picture');

        // The same with a group that has no trophies yet, which only the version tells of.
        unset($this->pictureServer->contents[$this->sony->iconUrl('trophy-3')]);
        $this->save($this->sony);
        $title = $this->sony->read();
        $this->sony->setVersion('02.00');
        $this->sony->addGroup('003', []);
        $this->updater->refresh($title, $this->once(fn () => $other->update($this->sony->read())));
        $this->assertSame(null, $verifiedAt(), 'a group without trophies');

        // An old answer doesn't make a newer title look verified later than it was either.
        $this->database->exec("UPDATE trophy_title SET verified_at = '2026-01-01 00:00:00'");
        $this->updater->update($title);
        $this->assertSame('2026-01-01 00:00:00', $verifiedAt(), 'an old answer');
    }

    public function testARescanIsNotDoneAgainBecauseAScanHasVerifiedTheTitle(): void
    {
        $this->save($this->sony);
        $this->database->exec('UPDATE trophy_title SET verified_at = NULL');
        $title = $this->sony->read();
        $other = $this->createUpdater(MysqlTestDatabase::openSecondConnection());

        $this->updater->refresh($title, $this->once(static fn () => $other->update($title)));

        $this->assertCount(6, $this->pictureServer->takeUrls());
    }

    public function testARescanFetchesEveryPictureAndTellsHowFarItHasCome(): void
    {
        $this->save($this->sony);
        $this->pictureServer->contents[$this->sony->iconUrl('title')] = FakePictureServer::picture('new cover');
        $progress = [];

        $update = $this->updater->refresh(
            $this->sony->read(),
            static function (int $done, int $total, string $name) use (&$progress): void {
                $progress[] = "{$done}/{$total} {$name}";
            }
        );

        $this->assertSame(['icon_url' => FakePictureServer::filename('new cover')], $update->title);
        $this->assertCount(6, $this->pictureServer->urls);
        $this->assertSame(
            ['1/5 Group default', '2/5 Trophy 0', '3/5 Trophy 1', '4/5 Group 001', '5/5 Trophy 2'],
            $progress
        );
        $this->assertSame(['GAME_HISTORY_SNAPSHOT'], $this->changelog());
    }

    public function testARescanKeepsTheHeadsetAmongThePlatforms(): void
    {
        $this->save($this->sony);

        // stored, from Sony, expected
        $cases = [
            ['PS4', 'PS4,PS5', 'PS4,PS5'],
            ['PS4,PSVR', 'PS4', 'PS4,PSVR'],
            ['PSVR', 'PS4', 'PSVR'],
            ['PSVR2', 'PS5', 'PSVR2'],
            ['PS5,PSVR2', 'PS5,PSPC', 'PS5,PC,PSVR2'],
            ['PSVR,PSVR2', 'PS4,PS5', 'PSVR2,PSVR'],
        ];

        foreach ($cases as [$stored, $sony, $expected]) {
            $this->fixture->execute('UPDATE trophy_title SET platform = ?', [$stored]);
            $this->sony->groups['trophyTitlePlatform'] = $sony;
            $this->updater->refresh($this->sony->read(), static fn () => null);

            $this->assertSame($expected, $this->fixture->fetchValue('SELECT platform FROM trophy_title'));
        }
    }

    public function testValuesThatSonyLeavesOut(): void
    {
        $this->sony->trophies['trophies'][0]['trophyRewardImageUrl'] = $this->sony->iconUrl('reward');
        $this->sony->trophies['trophies'][0]['trophyRewardName'] = 'Avatar';
        $this->save($this->sony);
        unset(
            $this->sony->trophies['trophies'][0]['trophyRewardImageUrl'],
            $this->sony->trophies['trophies'][0]['trophyRewardName'],
            $this->sony->groups['trophyGroups'][1]['trophyGroupName'],
        );

        $this->updater->update($this->sony->read());

        $this->assertSame(
            [[null, null]],
            $this->rows('SELECT reward_name, reward_image_url FROM trophy WHERE order_id = 0')
        );
        // A group without a name would be hard to find on the page of the game.
        $this->assertSame([['Group 001']], $this->rows("SELECT name FROM trophy_group WHERE group_id = '001'"));
    }

    private function pictureOf(string $icon): string
    {
        return FakePictureServer::filename($this->sony->iconUrl($icon));
    }

    /**
     * @return list<list<int>> how many titles, groups and trophies every entry in the history has
     */
    private function historyCounts(): array
    {
        return $this->rows(
            'SELECT 1,
                (SELECT COUNT(*) FROM trophy_group_history WHERE title_history_id = tth.id),
                (SELECT COUNT(*) FROM trophy_history WHERE title_history_id = tth.id)
            FROM trophy_title_history tth
            ORDER BY tth.id'
        );
    }

    /**
     * What somebody else does while a rescan has just begun.
     *
     * @param \Closure(): mixed $work
     * @return \Closure(): void for the progress of the rescan
     */
    private function once(\Closure $work): \Closure
    {
        $isDone = false;

        return static function () use ($work, &$isDone): void {
            if (!$isDone) {
                $isDone = true;
                $work();
            }
        };
    }
}
