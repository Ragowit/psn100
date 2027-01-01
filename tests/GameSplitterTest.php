<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Merge\GameMerger;
use PSN100\Merge\GameSplit;
use PSN100\Merge\GameSplitter;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\MergeProgress;
use PSN100\Merge\SplitOutcome;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MergeTestCase.php';

final class GameSplitterTest extends MergeTestCase
{
    private const string PS3 = 'NPWR00003_00';
    private const string OTHER_GAME = 'NPWR00009_00';

    private GameSplitter $splitter;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->splitter = new GameSplitter($this->database);
    }

    public function testAVersionIsTakenOut(): void
    {
        $groups = ['default' => ['First', 'Second', 'Extra'], '001' => ['Bonus']];
        $ps4 = $this->addGame(self::PS4, $groups, ['platform' => 'PSVITA,PS4']);
        $ps3 = $this->addGame(self::PS3, ['default' => ['First', 'Second']], ['platform' => 'PS3,PSVITA']);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First', 'Second']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00', 2 => '2020-02-02 00:00:00'], '2025-01-01 00:00:00');
        $this->play(self::PS3, '7', [0 => '2021-01-01 00:00:00'], '2022-01-01 00:00:00');
        $this->play(self::PS5, '7', [], '2021-01-01 00:00:00');
        $this->play(self::PS4, '8', [0 => '2020-01-01 00:00:00', 1 => '2020-02-02 00:00:00'], '2020-02-02 00:00:00');
        $this->play(self::PS5, '9', [0 => '2023-01-01 00:00:00'], '2023-01-01 00:00:00');
        $merged = $this->addMergedGame([...$groups, '002' => ['Forgotten']], $ps4, $ps3, $ps5);
        $progress = [];

        $split = $this->splitter->split($ps4, SplitOutcome::BothCount, new MergeProgress(
            static function (int $percent, string $message) use (&$progress): void {
                $progress[$message] = $percent;
            }
        ));

        $this->assertSame([$merged, null, ['Extra', 'Bonus']], $this->describe($split));
        $this->assertSame([0, null], $this->mergeStatus(self::PS4));
        $this->assertSame([], $this->connections(self::PS4));
        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS3));
        $this->assertSame([0 => 0, 1 => 1], $this->connections(self::PS3));

        // The merged game is what it would have been without the version.
        $this->assertSame(
            [0 => 'default First', 1 => 'default Second', 4 => '002 Forgotten'],
            $this->trophies(self::MERGED)
        );
        $this->assertSame(['002', 'default'], $this->groups(self::MERGED));
        $this->assertSame('PS3,PSVITA,PS5', $this->platform($merged));
        $this->assertSame(0, $this->countOrphans());
        $this->assertSame([0 => ['2021-01-01 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '7'));
        $this->assertSame(
            [1, 0, 0, 0, 33, '2022-01-01 00:00:00', '2021-01-01 00:00:00', '2021-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        $this->assertSame([], $this->fixture->fetchTrophies(self::MERGED, '8'));
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::MERGED, '8'));
        $this->assertSame(
            [1, 0, 0, 0, 33, '2023-01-01 00:00:00', '2023-01-01 00:00:00', '2023-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '9')
        );

        // The version has what it had.
        $this->assertSame('PSVITA,PS4', $this->platform($ps4));
        $this->assertSame(
            [2, 0, 0, 0, 50, '2025-01-01 00:00:00', '2020-01-01 00:00:00', '2020-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PS4, '7')
        );
        $this->assertSame([['GAME_RESET', $ps4, $merged]], $this->changelog());
        $this->assertSame(
            [
                'Taking the version out…' => 5,
                'Taking back the trophies of the players… (1/2)' => 32,
                'Taking back the trophies of the players… (2/2)' => 60,
                'Updating the players… (1/1)' => 90,
            ],
            $progress
        );
    }

    public function testTheMergedGameIsDeletedWhenOneVersionIsLeft(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First'], '001' => ['Extra']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $this->play(self::PS4, '7', [1 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $this->play(self::PS5, '7', [0 => '2021-01-01 00:00:00'], '2021-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First'], '001' => ['Extra']], $ps4, $ps5);

        $split = $this->splitter->split($ps4, SplitOutcome::BothCount);

        $this->assertSame([$merged, $ps5, []], $this->describe($split));
        $this->assertDeleted($merged);

        foreach ([self::PS4, self::PS5] as $version) {
            $this->assertSame([0, null], $this->mergeStatus($version));
            $this->assertSame(1, count($this->fixture->fetchTrophies($version, '7')));
        }

        $this->assertSame([50, 100], [
            $this->fixture->fetchTitlePlayer(self::PS4, '7')[4] ?? null,
            $this->fixture->fetchTitlePlayer(self::PS5, '7')[4] ?? null,
        ]);
        $this->assertSame([['GAME_DELETE', $merged, null]], $this->changelog());
        $this->assertSame('Racer', $this->fixture->fetchValue('SELECT extra FROM psn100_change'));
    }

    public function testTheWorseListIsObsoleteAndTheBetterOneReplacesIt(): void
    {
        foreach ([SplitOutcome::VersionIsObsolete, SplitOutcome::OthersAreObsolete] as $outcome) {
            foreach ([[self::PS5], [self::PS5, self::PS3]] as $others) {
                $this->setUp();
                $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
                $otherIds = array_map(fn (string $other): int => $this->addGame($other, ['default' => ['First']]), $others);
                $merged = $this->addMergedGame(['default' => ['First']], $ps4, ...$otherIds);

                $this->splitter->split($ps4, $outcome);

                $rest = count($others) === 1 ? $otherIds[0] : $merged;
                [$worse, $better] = $outcome === SplitOutcome::VersionIsObsolete ? [$ps4, $rest] : [$rest, $ps4];
                $this->assertSame([3, (string) $better], $this->statusAndReplacements($worse));
                $this->assertSame([0, null], $this->statusAndReplacements($better));
                $this->assertSame(['GAME_OBSOLETE', $worse, null], $this->changelog()[1]);
            }
        }
    }

    public function testAnObsoleteListKeepsItsOtherReplacementsAndThatItIsDelisted(): void
    {
        // A game that isn't obsolete can have ids from a time when it was.
        foreach ([[4, '77'], [1, null]] as [$status, $otherReplacements]) {
            foreach ([SplitOutcome::VersionIsObsolete, SplitOutcome::OthersAreObsolete] as $outcome) {
                $this->setUp();
                $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
                $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
                $ps3 = $this->addGame(self::PS3, ['default' => ['First']]);
                $merged = $this->addMergedGame(['default' => ['First']], $ps4, $ps5, $ps3);
                $this->change(
                    'trophy_title_meta',
                    ['status' => $status, 'obsolete_ids' => '77'],
                    ['np_communication_id' => self::MERGED]
                );
                $this->change('trophy_title_meta', ['obsolete_ids' => '88'], ['np_communication_id' => self::PS4]);

                $this->splitter->split($ps4, $outcome);

                [$worse, $better] = $outcome === SplitOutcome::VersionIsObsolete ? [$ps4, $merged] : [$merged, $ps4];
                $this->assertSame(
                    [4, implode(',', array_filter([$otherReplacements, $better]))],
                    $this->statusAndReplacements($worse)
                );
                $this->assertSame(['GAME_DELISTED_AND_OBSOLETE', $worse, null], $this->changelog()[1]);
            }
        }
    }

    public function testGamesThatTheMergedGameReplacedGetTheBetterListInstead(): void
    {
        $cases = [
            [SplitOutcome::VersionIsObsolete, [self::PS5], 'merged,1', '1,ps5'],
            [SplitOutcome::OthersAreObsolete, [self::PS5], 'merged,1', '1,ps4'],
            [SplitOutcome::BothCount, [self::PS5], 'merged,1', '1,ps5,ps4'],
            [SplitOutcome::VersionIsObsolete, [self::PS5, self::PS3], 'merged,1', 'merged,1'],
            [SplitOutcome::OthersAreObsolete, [self::PS5, self::PS3], 'merged,1', '1,ps4'],
            [SplitOutcome::OthersAreObsolete, [self::PS5, self::PS3], 'ps4,merged', 'ps4'],
            [SplitOutcome::BothCount, [self::PS5, self::PS3], 'merged,1', 'merged,1'],
        ];

        foreach ($cases as [$outcome, $others, $before, $after]) {
            $this->setUp();
            $old = $this->addGame(self::OTHER_GAME, ['default' => ['First']]);
            $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
            $otherIds = array_map(fn (string $other): int => $this->addGame($other, ['default' => ['First']]), $others);
            $merged = $this->addMergedGame(['default' => ['First']], $ps4, ...$otherIds);
            $ids = ['merged' => (string) $merged, 'ps4' => (string) $ps4, 'ps5' => (string) $otherIds[0]];
            $this->change(
                'trophy_title_meta',
                ['status' => 4, 'obsolete_ids' => strtr($before, $ids)],
                ['np_communication_id' => self::OTHER_GAME]
            );

            $this->splitter->split($ps4, $outcome);

            $this->assertSame([4, strtr($after, $ids)], $this->statusAndReplacements($old));
        }
    }

    public function testAGameNeverReplacesItself(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->addMergedGame(['default' => ['First']], $ps4, $ps5);
        $this->change(
            'trophy_title_meta',
            ['status' => 1, 'obsolete_ids' => (string) $merged],
            ['np_communication_id' => self::PS5]
        );

        $this->splitter->split($ps4, SplitOutcome::VersionIsObsolete);

        $this->assertSame([1, null], $this->statusAndReplacements($ps5));
    }

    public function testTheVersionsKeepWhatWasDecidedAboutTheMergedGame(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Second']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First', 'Second']]);
        $ps3 = $this->addGame(self::PS3, ['default' => ['First', 'Second']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First', 'Second']], $ps4, $ps5, $ps3);
        $this->fixture->setUnobtainable(self::MERGED, 1);
        $this->change(
            'trophy_title_meta',
            ['status' => 4, 'obsolete_ids' => '77,78', 'message' => 'The servers are closed.'],
            ['np_communication_id' => self::MERGED]
        );
        $this->change(
            'trophy_title_meta',
            ['status' => 1, 'obsolete_ids' => '5', 'message' => 'Not in the store.'],
            ['np_communication_id' => self::PS5]
        );
        $this->fixture->execute(
            "INSERT INTO igdb_link (np_communication_id, igdb_game_id, source, linked_at, missing_at)
            VALUES (?, 1000, 2, '2026-01-01', '2026-02-02'), (?, 2000, 1, '2026-03-03', NULL)",
            [self::MERGED, self::PS5]
        );
        $this->fixture->execute(
            "INSERT INTO igdb_rejection (np_communication_id, igdb_game_id, rejected_at)
            VALUES (?, 3000, '2026-01-01'), (?, 4000, '2026-01-01'), (?, 4000, '2025-01-01')",
            [self::MERGED, self::MERGED, self::PS5]
        );

        $this->splitter->reset($merged);

        $this->assertSame([4, '77,78'], $this->statusAndReplacements($ps4));
        $this->assertSame([4, '77,78'], $this->statusAndReplacements($ps3));
        $this->assertSame([1, '5'], $this->statusAndReplacements($ps5));
        $this->assertSame(
            [
                self::PS3 => 'The servers are closed.',
                self::PS4 => 'The servers are closed.',
                self::PS5 => 'Not in the store.',
            ],
            $this->fixture->execute(
                'SELECT np_communication_id, message FROM trophy_title_meta WHERE np_communication_id <> ? ORDER BY 1',
                [self::MERGED]
            )->fetchAll(PDO::FETCH_KEY_PAIR)
        );
        $this->assertSame(
            [
                self::MERGED => [1000, 2, '2026-01-01 00:00:00', '2026-02-02 00:00:00'],
                self::PS3 => [1000, 2, '2026-01-01 00:00:00', '2026-02-02 00:00:00'],
                self::PS4 => [1000, 2, '2026-01-01 00:00:00', '2026-02-02 00:00:00'],
                self::PS5 => [2000, 1, '2026-03-03 00:00:00', null],
            ],
            $this->fixture->execute(
                'SELECT np_communication_id, igdb_game_id, source, linked_at, missing_at FROM igdb_link ORDER BY 1'
            )->fetchAll(PDO::FETCH_NUM | PDO::FETCH_UNIQUE)
        );
        $this->assertSame(
            [
                [self::PS3, 3000, '2026-01-01 00:00:00'],
                [self::PS3, 4000, '2026-01-01 00:00:00'],
                [self::PS4, 3000, '2026-01-01 00:00:00'],
                [self::PS4, 4000, '2026-01-01 00:00:00'],
                [self::PS5, 3000, '2026-01-01 00:00:00'],
                [self::PS5, 4000, '2025-01-01 00:00:00'],
            ],
            $this->fixture->execute(
                'SELECT np_communication_id, igdb_game_id, rejected_at
                FROM igdb_rejection
                WHERE np_communication_id <> ?
                ORDER BY 1, 2',
                [self::MERGED]
            )->fetchAll(PDO::FETCH_NUM)
        );

        // The trophy is unobtainable in the versions too, and the totals are right.
        $this->assertSame([[1, 100], [1, 100]], [
            $this->fixture->execute('SELECT bronze, 100 FROM trophy_title WHERE id = ?', [$ps4])->fetch(PDO::FETCH_NUM),
            [
                $this->fixture->fetchTitlePlayer(self::PS4, '7')[0] ?? null,
                $this->fixture->fetchTitlePlayer(self::PS4, '7')[4] ?? null,
            ],
        ]);
    }

    public function testAVersionOfAMergedGameWithTheStatusMergedBecomesNormal(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $this->addMergedGame(['default' => ['First']], $ps4, $ps5);
        $this->change(
            'trophy_title_meta',
            ['status' => GameAvailabilityStatus::MERGED->value, 'obsolete_ids' => '77'],
            ['np_communication_id' => self::MERGED]
        );

        $this->splitter->split($ps4, SplitOutcome::BothCount);

        foreach ([self::PS4 => $ps4, self::PS5 => $ps5] as $version => $gameId) {
            $this->assertSame([0, null], $this->mergeStatus($version));
            $this->assertSame([0, null], $this->statusAndReplacements($gameId));
        }
    }

    public function testOnlyAVersionWithOthersIsTakenOut(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->addMergedGame(['default' => ['First']], $ps4);
        $split = fn (int $gameId): Closure => fn (): GameSplit => $this->splitter->split($gameId, SplitOutcome::BothCount);

        $this->assertRefused('There is no game with id 99.', $split(99));
        $this->assertRefused("Game {$ps5} is not a version of a merged game.", $split($ps5));
        $this->assertRefused("Game {$merged} is not a version of a merged game.", $split($merged));
        $this->assertRefused(
            "Game {$ps4} is the only version of game {$merged}. Delete the merged game instead.",
            $split($ps4)
        );
        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS4));
        $this->assertSame([0 => 0], $this->connections(self::PS4));
    }

    public function testAResetGameHasNoVersionsAndNoPlayers(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $this->play(self::PS5, '8', [0 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First']], $ps4, $ps5);
        $this->change(
            'trophy_title_meta',
            ['owners' => 2, 'owners_completed' => 2],
            ['np_communication_id' => self::MERGED]
        );

        $this->splitter->reset($merged);

        foreach ([self::PS4 => '7', self::PS5 => '8'] as $version => $player) {
            $this->assertSame([0, null], $this->mergeStatus($version));
            $this->assertSame([], $this->connections($version));
            $this->assertSame(1, count($this->fixture->fetchTrophies($version, $player)));
            $this->assertSame([], $this->fixture->fetchTrophies(self::MERGED, $player));
            $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::MERGED, $player));
        }

        $this->assertSame([0 => 'default First'], $this->trophies(self::MERGED));
        $this->assertSame([0, 0], $this->fixture->execute(
            'SELECT owners, owners_completed FROM trophy_title_meta WHERE np_communication_id = ?',
            [self::MERGED]
        )->fetch(PDO::FETCH_NUM));
        $this->assertSame([['GAME_RESET', $merged, null]], $this->changelog());
    }

    public function testADeletedGameIsNoReplacementAnymore(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First']], $ps4, $ps5);
        $old = $this->addGame(self::OTHER_GAME, ['default' => ['First']]);
        $older = $this->addGame('NPWR00008_00', ['default' => ['First']]);
        $normal = $this->addGame('NPWR00007_00', ['default' => ['First']]);

        foreach ([[$old, 3, $merged], [$older, 3, "{$old}, {$merged}"], [$normal, 0, $merged]] as [$id, $status, $ids]) {
            $this->fixture->execute(
                'UPDATE trophy_title_meta JOIN trophy_title USING (np_communication_id)
                SET status = ?, obsolete_ids = ?
                WHERE id = ?',
                [$status, (string) $ids, $id]
            );
        }

        $this->assertSame([$old], $this->splitter->delete($merged));

        $this->assertDeleted($merged);
        $this->assertSame([3, null], $this->statusAndReplacements($old));
        $this->assertSame([3, (string) $old], $this->statusAndReplacements($older));
        $this->assertSame([0, null], $this->statusAndReplacements($normal));
        $this->assertSame([0, null], $this->mergeStatus(self::PS4));
        $this->assertSame([0, null], $this->mergeStatus(self::PS5));
        $this->assertSame([['GAME_DELETE', $merged, null]], $this->changelog());
    }

    public function testOnlyMergedGamesAreResetAndDeleted(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);

        foreach (['reset', 'delete'] as $method) {
            $this->assertRefused("Game {$ps4} is not a merged game.", fn () => $this->splitter->$method($ps4));
            $this->assertRefused('There is no game with id 99.', fn () => $this->splitter->$method(99));
        }
    }

    public function testVersionsThatAreOnlyHalfMergedAreTakenOutToo(): void
    {
        foreach ([[self::PS3, self::PS4, self::PS5], [self::PS4, self::PS5, self::PS3]] as [$first, $second, $last]) {
            $this->setUp();
            $ids = [];

            foreach ([self::PS3, self::PS4, self::PS5] as $version) {
                $ids[$version] = $this->addGame($version, ['default' => ['First']]);
            }

            $merged = $this->addMergedGame(['default' => ['First']], ...array_values($ids));
            // Single trophies could once be merged without the game.
            $this->change(
                'trophy_title_meta',
                ['parent_np_communication_id' => null],
                ['np_communication_id' => self::PS4]
            );
            $this->fixture->execute('DELETE FROM trophy_merge WHERE child_np_communication_id = ?', [self::PS5]);
            $split = fn (string $version): array => $this->describe(
                $this->splitter->split($ids[$version], SplitOutcome::BothCount)
            );

            $this->assertSame([$merged, null, []], $split($first));
            $this->assertSame([$merged, $ids[$last], []], $split($second));

            foreach (array_keys($ids) as $version) {
                $this->assertSame([0, null], $this->mergeStatus($version));
                $this->assertSame([], $this->connections($version));
            }
        }
    }

    public function testAVersionThatSomebodyElseTakesOutFirstIsLeftAlone(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $ps3 = $this->addGame(self::PS3, ['default' => ['First']]);
        $otherMerged = $this->addGame(self::OTHER_MERGED, ['default' => ['First']]);
        $this->addMergedGame(['default' => ['First']], $ps4, $ps5, $ps3);
        $split = function (int $versionId, \Closure $interruption): Closure {
            $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
            $connection->interruptBefore('FOR UPDATE', $interruption);

            return fn (): GameSplit => new GameSplitter($connection)->split($versionId, SplitOutcome::VersionIsObsolete);
        };

        $this->assertRefused(
            'A child game can only have one parent. NPWR00003_00 is already merged into MERGE_000002.',
            $split($ps3, function () use ($ps3, $otherMerged): void {
                $this->splitter->split($ps3, SplitOutcome::BothCount);
                new GameMerger($this->database)->merge($ps3, $otherMerged, MergeMethod::Order);
            })
        );
        $this->assertSame([2, self::OTHER_MERGED], $this->mergeStatus(self::PS3));

        $this->assertRefused(
            "Game {$ps4} is not a version of a merged game.",
            $split($ps4, fn (): GameSplit => $this->splitter->split($ps4, SplitOutcome::BothCount))
        );
        $this->assertSame([0, null], $this->mergeStatus(self::PS4));
    }

    public function testAVersionThatIsMergedRightBeforeIsTakenOutToo(): void
    {
        foreach (['reset', 'delete'] as $method) {
            $this->setUp();
            $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
            $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
            $merged = $this->addMergedGame(['default' => ['First']], $ps4);
            $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
            $connection->interruptBefore(
                'FOR UPDATE',
                fn (): array => new GameMerger($this->database)->merge($ps5, $merged, MergeMethod::Order)
            );

            new GameSplitter($connection)->$method($merged);

            foreach ([self::PS4, self::PS5] as $version) {
                $this->assertSame([0, null], $this->mergeStatus($version));
                $this->assertSame([], $this->connections($version));
            }
        }
    }

    public function testAnInterruptionLeavesNothingBehind(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Second']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $ps3 = $this->addGame(self::PS3, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00', 1 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $this->play(self::PS5, '7', [0 => '2021-01-01 00:00:00'], '2021-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First', 'Second']], $ps4, $ps5, $ps3);
        $tables = [
            'trophy', 'trophy_earned', 'trophy_group', 'trophy_merge', 'trophy_meta', 'trophy_title',
            'trophy_title_meta', 'trophy_title_player',
        ];
        $checksums = fn (): array => array_map(
            fn (string $table): mixed => $this->database->query("CHECKSUM TABLE {$table}")->fetchColumn(1),
            $tables
        );
        $before = $checksums();
        $works = [
            fn (MergeProgress $progress) => $this->splitter->split($ps4, SplitOutcome::BothCount, $progress),
            fn (MergeProgress $progress) => $this->splitter->reset($merged, $progress),
            fn (MergeProgress $progress) => $this->splitter->delete($merged, $progress),
        ];

        foreach ($works as $work) {
            try {
                $work(new MergeProgress(
                    static fn (int $percent): null => $percent < 90 ? null : throw new RuntimeException('Interrupted.')
                ));
                $this->fail('Expected an interruption.');
            } catch (RuntimeException $exception) {
                $this->assertSame('Interrupted.', $exception->getMessage());
            }

            $this->assertSame($before, $checksums());
            $this->assertSame([], $this->changelog());
        }
    }

    public function testASplitStartsOverWhenAScanIsInTheWay(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2020-01-01 00:00:00'], '2020-01-01 00:00:00');
        $merged = $this->addMergedGame(['default' => ['First']], $ps4, $ps5);
        $sleeper = $this->standInTheWay(static fn (PDO $other): array => $other->query(
            "SELECT status FROM trophy_title_meta WHERE np_communication_id = 'NPWR00004_00' FOR SHARE"
        )->fetchAll());

        new GameSplitter($this->database, $sleeper)->split($ps4, SplitOutcome::BothCount);

        $this->assertDeleted($merged);
        $this->assertSame(['7'], array_map(strval(...), $this->fixture->execute(
            'SELECT account_id FROM trophy_title_player WHERE np_communication_id = ?',
            [self::PS4]
        )->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @param array<string, list<string>> $groups
     */
    private function addMergedGame(array $groups, int ...$versionIds): int
    {
        $merged = $this->addGame(self::MERGED, $groups);

        foreach ($versionIds as $versionId) {
            new GameMerger($this->database)->merge($versionId, $merged, MergeMethod::Name);
        }

        $this->fixture->execute('DELETE FROM psn100_change');

        return $merged;
    }

    private function assertDeleted(int $mergedGameId): void
    {
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_title WHERE id = ?', [$mergedGameId]));
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_merge'));
        $this->assertSame(0, $this->countOrphans());

        foreach (['trophy', 'trophy_group', 'trophy_title_meta', 'trophy_title_player'] as $table) {
            $this->assertSame(0, $this->fixture->fetchValue(
                "SELECT COUNT(*) FROM {$table} WHERE np_communication_id = ?",
                [self::MERGED]
            ));
        }
    }

    /**
     * @return int how much is left of trophies that have been deleted
     */
    private function countOrphans(): int
    {
        return $this->fixture->fetchValue(
            'SELECT COUNT(*)
            FROM (SELECT trophy_id FROM trophy_earned UNION ALL SELECT trophy_id FROM trophy_meta) used
            WHERE trophy_id NOT IN (SELECT id FROM trophy)'
        );
    }

    /**
     * @return array{int, int|null, list<string>}
     */
    private function describe(GameSplit $split): array
    {
        return [$split->mergedGameId, $split->lastVersionId, $split->deletedTrophies];
    }

    /**
     * @return list<string>
     */
    private function groups(string $npCommunicationId): array
    {
        return $this->fixture->execute(
            'SELECT group_id FROM trophy_group WHERE np_communication_id = ? ORDER BY group_id',
            [$npCommunicationId]
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    private function platform(int $gameId): mixed
    {
        return $this->fixture->fetchValue('SELECT platform FROM trophy_title WHERE id = ?', [$gameId]);
    }

    /**
     * @return array{int, string|null}
     */
    private function statusAndReplacements(int $gameId): array
    {
        return $this->fixture->execute(
            'SELECT status, obsolete_ids
            FROM trophy_title_meta
            JOIN trophy_title USING (np_communication_id)
            WHERE id = ?',
            [$gameId]
        )->fetch(PDO::FETCH_NUM);
    }
}
