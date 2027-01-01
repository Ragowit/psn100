<?php

declare(strict_types=1);

use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;
use PSN100\Merge\MergeProgress;
use PSN100\TrophyCalculator;

require_once __DIR__ . '/MergeTestCase.php';

final class GameMergerTest extends MergeTestCase
{
    private GameMerger $merger;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->merger = new GameMerger($this->database);
    }

    public function testTheMergedGameHasWhatThePlayersHaveInItsVersions(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Second', ['name' => 'Third', 'type' => 'silver']]], [
            'platform' => 'PS4',
        ]);
        $merged = $this->addGame(self::MERGED, [
            'default' => ['First', 'Second', ['name' => 'Third', 'type' => 'silver']],
        ]);
        $this->play(self::PS4, '7', [0 => '2024-01-01 00:00:00', 1 => null, 2 => '2024-03-03 00:00:00'], '2024-03-04 00:00:00');
        $this->play(self::PS4, '8', [], '2024-05-05 00:00:00');
        $this->play(self::MERGED, '7', [1 => '2022-02-02 00:00:00', 2 => '2025-01-01 00:00:00'], '2025-01-02 00:00:00');
        $progress = [];

        $problems = $this->merger->merge($ps4, $merged, MergeMethod::Order, new MergeProgress(
            static function (int $percent, string $message) use (&$progress): void {
                $progress[$message] = $percent;
            }
        ));

        $this->assertSame([], $problems);
        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS4));
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $this->connections(self::PS4));
        $this->assertSame(
            [
                0 => ['2024-01-01 00:00:00', null, 1],
                1 => ['2022-02-02 00:00:00', null, 1],
                2 => ['2024-03-03 00:00:00', null, 1],
            ],
            $this->fixture->fetchTrophies(self::MERGED, '7')
        );
        $this->assertSame(
            [2, 1, 0, 0, 100, '2025-01-02 00:00:00', '2022-02-02 00:00:00', '2024-03-03 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        $this->assertSame(
            [0, 0, 0, 0, 0, '2024-05-05 00:00:00', null, null],
            $this->fixture->fetchTitlePlayer(self::MERGED, '8')
        );
        $this->assertSame('PS4,PS5', $this->fixture->fetchValue('SELECT platform FROM trophy_title WHERE id = ?', [$merged]));
        $this->assertSame([['GAME_MERGE', $ps4, $merged]], $this->changelog());
        $this->assertSame(
            [
                'Matching trophies by order…' => 5,
                'Copying the trophies of the players… (1/3)' => 30,
                'Copying the trophies of the players… (2/3)' => 45,
                'Copying the trophies of the players… (3/3)' => 60,
                'Updating the players… (2/2)' => 95,
            ],
            $progress
        );
    }

    public function testVersionsInDifferentOrdersAreMergedByName(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', ' second', 'Same', 'First', 'Same', 'Extra']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second', 'Same', 'Same']]);

        $problems = $this->merger->merge($ps4, $merged, MergeMethod::Name);

        $this->assertSame([0 => 0, 1 => 2, 3 => 1], $this->connections(self::PS4));
        $this->assertSame(
            array_map(
                fn (int $orderId, string $name): string => sprintf(
                    '"%s" (trophy %d) couldn\'t be merged.',
                    $name,
                    $this->fixture->trophyId(self::PS4, $orderId)
                ),
                [2, 4, 5],
                ['Same', 'Same', 'Extra']
            ),
            $problems
        );
    }

    public function testVersionsInDifferentLanguagesAreMergedByIcon(): void
    {
        $trophies = static fn (array $icons): array => array_map(
            static fn (string $name, string $icon): array => ['name' => $name, 'icon_url' => $icon],
            array_keys($icons),
            $icons
        );
        $ps4 = $this->addGame(self::PS4, [
            'default' => $trophies(['Eins' => 'a.png', 'Zwei' => 'b.png', 'Drei' => '.png', 'Vier' => 'c.png']),
        ]);
        $merged = $this->addGame(self::MERGED, [
            'default' => $trophies(['Two' => 'b.png', 'One' => 'a.png', 'Three' => '.png', 'Four' => 'd.png']),
        ]);

        $this->merger->merge($ps4, $merged, MergeMethod::Icon);

        $this->assertSame([0 => 1, 1 => 0], $this->connections(self::PS4));
    }

    public function testAPersonIsToldAboutTrophiesThatLookLikeOthers(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', 'Second', 'First', 'Dritte']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second', 'Third']]);

        $problems = $this->merger->merge($ps4, $merged, MergeMethod::Order);

        $this->assertSame([0 => 0, 1 => 1, 2 => 2, 3 => 3], $this->connections(self::PS4));
        $this->assertSame(
            [
                sprintf(
                    '"Second" (trophy %d) was merged with "First" (trophy %d), but looks like "Second" (trophy %d).',
                    $this->fixture->trophyId(self::PS4, 1),
                    $this->fixture->trophyId(self::MERGED, 1),
                    $this->fixture->trophyId(self::MERGED, 2)
                ),
                sprintf(
                    '"First" (trophy %d) was merged with "Second" (trophy %d), but looks like "First" (trophy %d).',
                    $this->fixture->trophyId(self::PS4, 2),
                    $this->fixture->trophyId(self::MERGED, 2),
                    $this->fixture->trophyId(self::MERGED, 1)
                ),
            ],
            $problems
        );
        // The trophies are left where they are, also when the merge is done again.
        $this->assertSame($problems, $this->merger->merge($ps4, $merged, MergeMethod::Order));
        $this->assertSame([['GAME_MERGE', $ps4, $merged]], $this->changelog());
    }

    public function testAMergeWithTheWrongMethodCanBeDoneAgainWithTheRightOne(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', 'Dritte', 'First', 'New', 'Second']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'Third', 'Second', 'First']]);
        $this->play(self::PS4, '7', [1 => '2024-01-01 00:00:00', 2 => '2024-01-02 00:00:00'], '2024-01-02 00:00:00');
        $this->play(self::PS4, '8', [3 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $problems = $this->merger->merge($ps4, $merged, MergeMethod::Order);
        $this->assertSame([0 => 0, 1 => 1, 2 => 2, 3 => 3], $this->connections(self::PS4));
        $this->assertSame(
            sprintf(
                '"New" (trophy %d) was merged with "First" (trophy %d), which looks like "First" (trophy %d).',
                $this->fixture->trophyId(self::PS4, 3),
                $this->fixture->trophyId(self::MERGED, 3),
                $this->fixture->trophyId(self::PS4, 2)
            ),
            array_last($problems)
        );

        $problems = $this->merger->merge($ps4, $merged, MergeMethod::Name);

        $this->assertSame(
            [sprintf('"New" (trophy %d) couldn\'t be merged.', $this->fixture->trophyId(self::PS4, 3))],
            $problems
        );
        // The second one has another name, but nothing says that it is wrong.
        $this->assertSame([0 => 0, 1 => 1, 2 => 3, 4 => 2], $this->connections(self::PS4));
        $this->assertSame([1, 3], array_keys($this->fixture->fetchTrophies(self::MERGED, '7')));
        $this->assertSame(66, $this->fixture->fetchTitlePlayer(self::MERGED, '7')[4]);
        $this->assertSame([], $this->fixture->fetchTrophies(self::MERGED, '8'));
        $this->assertSame(0, $this->fixture->fetchTitlePlayer(self::MERGED, '8')[4]);
        $this->assertCount(2, $this->changelog());
    }

    public function testGamesWithoutACommonTrophyAreNotMerged(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Second']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Boat', 'Car']]);

        $this->assertRefused(
            'None of the trophies match, so the games were not merged.',
            fn (): array => $this->merger->merge($ps4, $merged, MergeMethod::Name)
        );
        $this->assertSame([0, null], $this->mergeStatus(self::PS4));
        $this->assertSame([], $this->changelog());
    }

    public function testAnInterruptedMergeLeavesNothingBehind(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');

        try {
            $this->merger->merge($ps4, $merged, MergeMethod::Order, new MergeProgress(
                static fn (int $percent): null => $percent < 95 ? null : throw new RuntimeException('Interrupted.')
            ));
            $this->fail('Expected an interruption.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted.', $exception->getMessage());
        }

        $this->assertSame([0, null], $this->mergeStatus(self::PS4));
        $this->assertSame([], $this->connections(self::PS4));
        $this->assertSame([], $this->fixture->fetchTrophies(self::MERGED, '7'));
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::MERGED, '7'));
    }

    public function testAMergeCanBeDoneAgainWhenAVersionHasMoreTrophies(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', 'Second', 'First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second']]);
        $this->play(self::PS4, '7', [1 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $this->merger->merge($ps4, $merged, MergeMethod::Name);

        // Nothing is new, not even with a method that would pair the trophies in another way.
        $this->merger->merge($ps4, $merged, MergeMethod::Order);
        $this->assertSame([['GAME_MERGE', $ps4, $merged]], $this->changelog());

        foreach ([self::PS4, self::MERGED] as $game) {
            $this->fixture->addTrophy($game, 'default', 3, 'gold');
        }
        $this->play(self::PS4, '7', [3 => '2025-01-01 00:00:00'], '2025-01-01 00:00:00');
        $this->assertSame([], $this->merger->merge($ps4, $merged, MergeMethod::Order));

        $this->assertSame([0 => 0, 1 => 2, 2 => 1, 3 => 3], $this->connections(self::PS4));
        $this->assertSame(
            [1, 0, 1, 0, 87, '2025-01-01 00:00:00', '2024-01-01 00:00:00', '2025-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        $this->assertCount(2, $this->changelog());
    }

    public function testSingleTrophiesOfSeveralVersionsCanBeMerged(): void
    {
        $this->addGame(self::PS4, ['default' => ['First', 'Second']], ['platform' => 'PS4']);
        $this->addGame(self::PS5, ['default' => ['First', 'Second']], ['platform' => 'PS5']);
        $this->addGame(self::MERGED, ['default' => ['First', 'Other']], ['platform' => 'PS5']);
        $this->play(self::PS4, '7', [1 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $this->play(self::PS5, '8', [0 => '2024-02-02 00:00:00'], '2024-02-02 00:00:00');

        $this->merger->connectTrophies($this->fixture->trophyId(self::MERGED, 1), [
            $this->fixture->trophyId(self::PS4, 1),
            $this->fixture->trophyId(self::PS5, 0),
        ]);

        $this->assertSame([1 => 1], $this->connections(self::PS4));
        $this->assertSame([0 => 1], $this->connections(self::PS5));
        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS4));
        $this->assertSame([2, self::MERGED], $this->mergeStatus(self::PS5));
        $this->assertSame('PS4,PS5', $this->fixture->fetchValue(
            'SELECT platform FROM trophy_title WHERE np_communication_id = ?',
            [self::MERGED]
        ));
        $this->assertSame([1 => ['2024-01-01 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '7'));
        $this->assertSame([1 => ['2024-02-02 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '8'));
        $this->assertSame(50, $this->fixture->fetchTitlePlayer(self::MERGED, '8')[4]);
    }

    public function testATrophyThatWasMergedWithTheWrongOneCanBeMoved(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Boat', ['name' => 'Car', 'type' => 'gold']]]);
        $ps5 = $this->addGame(self::PS5, ['default' => [['name' => 'Car', 'type' => 'gold'], 'Boat']]);
        $merged = $this->addGame(self::MERGED, ['default' => [['name' => 'Car', 'type' => 'gold'], 'Boat']]);
        $this->play(self::PS4, '7', [0 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $this->play(self::PS5, '7', [1 => '2024-05-05 00:00:00'], '2024-05-05 00:00:00');
        $this->play(self::PS5, '8', [0 => '2024-06-06 00:00:00'], '2024-06-06 00:00:00');
        $this->merger->merge($ps5, $merged, MergeMethod::Order);
        $this->merger->merge($ps4, $merged, MergeMethod::Order);
        $this->assertSame([0, 1], array_keys($this->fixture->fetchTrophies(self::MERGED, '7')));
        // Sony has changed the date since it was saved in the merged game.
        $this->change('trophy_earned', ['earned_date' => '2023-03-03 00:00:00'], [
            'trophy_id' => $this->fixture->trophyId(self::MERGED, 0),
            'account_id' => '8',
        ]);
        new TrophyCalculator($this->database)->recalculatePlayers(self::MERGED, ['8' => '2024-06-06 00:00:00']);
        $others = $this->fixture->fetchTitlePlayer(self::MERGED, '8');

        $this->merger->connectTrophies(
            $this->fixture->trophyId(self::MERGED, 1),
            [$this->fixture->trophyId(self::PS4, 0)]
        );
        $this->merger->connectTrophies(
            $this->fixture->trophyId(self::MERGED, 0),
            [$this->fixture->trophyId(self::PS4, 1)]
        );

        $this->assertSame([0 => 1, 1 => 0], $this->connections(self::PS4));
        $this->assertSame([1 => ['2024-01-01 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '7'));
        $this->assertSame(
            [1, 0, 0, 0, 14, '2024-05-05 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED, '7')
        );
        // The others have what they had.
        $this->assertSame([0 => ['2023-03-03 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '8'));
        $this->assertSame($others, $this->fixture->fetchTitlePlayer(self::MERGED, '8'));
        $this->assertSame([85, '2023-03-03 00:00:00'], [$others[4], $others[6]]);
    }

    public function testAVersionCanOnlyBeAPartOfOneMergedGame(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Second']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First', 'Second']]);
        $otherMerged = $this->addGame(self::OTHER_MERGED, ['default' => ['First', 'Second']]);
        $message = 'A child game can only have one parent. NPWR00004_00 is already merged into MERGE_000001.';
        $merge = fn (): array => $this->merger->merge($ps4, $otherMerged, MergeMethod::Order);
        $this->merger->merge($ps4, $merged, MergeMethod::Order);

        $this->assertRefused($message, $merge);
        $this->assertRefused($message, fn () => $this->merger->connectTrophies(
            $this->fixture->trophyId(self::OTHER_MERGED, 0),
            [$this->fixture->trophyId(self::PS4, 0)]
        ));

        // One of the two is enough.
        $this->fixture->execute('DELETE FROM trophy_merge');
        $this->assertRefused($message, $merge);
        $this->fixture->addMerge(self::PS4, self::MERGED);
        $this->fixture->execute('UPDATE trophy_title_meta SET parent_np_communication_id = NULL, status = 0');
        $this->assertRefused($message, $merge);
    }

    public function testOnlyGamesFromSonyAreMergedAndOnlyIntoMergedGames(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First']]);

        $this->assertRefused(
            'Parent must be a merge title.',
            fn (): array => $this->merger->merge($ps4, $ps5, MergeMethod::Order)
        );
        $this->assertRefused(
            "Child can't be a merge title.",
            fn (): array => $this->merger->merge($merged, $merged, MergeMethod::Order)
        );
        $this->assertRefused(
            'There is no game with id 999999.',
            fn (): array => $this->merger->merge(999999, $merged, MergeMethod::Order)
        );
        $this->assertRefused(
            'There is no trophy with id 999999999.',
            fn () => $this->merger->connectTrophies(999999999, [1])
        );
    }

    public function testAMergeStartsOverWhenAScanIsInTheWay(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $merged = $this->addGame(self::MERGED, ['default' => ['First']]);
        $this->play(self::PS4, '7', [0 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');
        $giveWay = $this->standInTheWay(static fn (PDO $scan) => $scan->exec(
            "UPDATE trophy_earned SET earned_date = '2020-01-01 00:00:00'"
        ));

        new GameMerger($this->database, $giveWay)->merge($ps4, $merged, MergeMethod::Order);

        $this->assertSame([0 => ['2024-01-01 00:00:00', null, 1]], $this->fixture->fetchTrophies(self::MERGED, '7'));
    }
}
