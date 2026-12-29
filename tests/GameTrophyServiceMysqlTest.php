<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;
use PSN100\Game\GameTrophyService;
use PSN100\Game\PlayerTrophyGroup;
use PSN100\GameTrophySort;
use PSN100\PlayerTrophy;
use PSN100\TrophyCounts;
use PSN100\TrophyProgress;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class GameTrophyServiceMysqlTest extends TestCase
{
    private const string NP_COMMUNICATION_ID = 'NPWR00001_00';

    /** MySQL would find both of these if it compared the account ids as floating-point numbers. */
    private const string ACCOUNT_ID = '18446744073709551615';
    private const string OTHER_ACCOUNT_ID = '18446744073709551614';

    public function testEachGroupHasItsOwnTrophiesAndProgress(): void
    {
        $service = self::createService();
        if ($service === null) {
            return;
        }

        $this->assertSame(
            [
                // Trophies by name, whether they are earned, and the bronze trophies, gold trophies and percent.
                'default' => [['bronze 0' => true, 'bronze 1' => false, 'silver 2' => true], [1, 0, 50]],
                '001' => [['gold 3' => false, 'silver 4' => true], [0, 0, 25]],
                '002' => [[], [0, 0, 100]],
            ],
            self::summarize($service->getTrophyGroups(self::createGame(), self::createPlayer(), GameTrophySort::Default)),
            'The unobtainable trophy is shown but not counted.'
        );
    }

    public function testATrophyHasTheProgressAndTheDateOfThePlayer(): void
    {
        $service = self::createService();
        if ($service === null) {
            return;
        }

        $game = self::createGame();
        [$base, $expansion] = $service->getTrophyGroups($game, self::createPlayer(), GameTrophySort::Default);

        $this->assertSame('2026-01-05 00:00:00', $base->trophies[0]->earnedDate);
        $this->assertSame([5, 10], [$expansion->trophies[0]->progress, $expansion->trophies[0]->trophy->progressTarget]);
        $this->assertTrue($base->trophies[0]->trophy->game === $game);
        $this->assertSame([2, 1], [$base->group->trophies->bronze, $expansion->group->trophies->gold]);
    }

    public function testWithoutAPlayerWhoHasPlayedTheGameNothingIsEarned(): void
    {
        $service = self::createService();
        if ($service === null) {
            return;
        }

        foreach ([null, new GamePlayer('5', 'Newcomer')] as $player) {
            $groups = self::summarize($service->getTrophyGroups(self::createGame(), $player, GameTrophySort::Default));

            $this->assertSame([null, null, null], array_column($groups, 1));
            $this->assertSame(['gold 3' => false, 'silver 4' => false], $groups['001'][0]);
        }
    }

    public function testTheTrophiesAreSorted(): void
    {
        $service = self::createService();
        if ($service === null) {
            return;
        }

        $sorts = [
            [GameTrophySort::Default, self::createPlayer(), ['bronze 0', 'bronze 1', 'silver 2']],
            // The most common first, and those that are equally common by type.
            [GameTrophySort::Rarity, self::createPlayer(), ['bronze 1', 'bronze 0', 'silver 2']],
            [GameTrophySort::Rarity, null, ['bronze 1', 'bronze 0', 'silver 2']],
            [GameTrophySort::Date, self::createPlayer(), ['silver 2', 'bronze 0', 'bronze 1']],
            [GameTrophySort::Date, null, ['bronze 0', 'bronze 1', 'silver 2']],
        ];

        foreach ($sorts as [$sort, $player, $expected]) {
            $groups = self::summarize($service->getTrophyGroups(self::createGame(), $player, $sort));

            $this->assertSame($expected, array_keys($groups['default'][0]));
        }
    }

    public function testEarnedTrophiesAndCompletedGroupsCanBeLeftOut(): void
    {
        $service = self::createService();
        if ($service === null) {
            return;
        }

        $groups = $service->getTrophyGroups(self::createGame(), self::createPlayer(), GameTrophySort::Default, true);

        $this->assertSame(
            ['default' => [['bronze 1' => false], [1, 0, 50]], '001' => [['gold 3' => false], [0, 0, 25]]],
            self::summarize($groups)
        );
    }

    private static function createGame(): GameDetails
    {
        return new GameDetails(1, 'Game', self::NP_COMMUNICATION_ID);
    }

    private static function createPlayer(): GamePlayer
    {
        return new GamePlayer(self::ACCOUNT_ID, 'Player', new TrophyProgress(new TrophyCounts(), 40));
    }

    private static function createService(): ?GameTrophyService
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return null;
        }

        $fixture = new MysqlTrophyFixture($database);
        // Added in another order than the pages show them. Group 002 has no trophies.
        $fixture->addTitle(self::NP_COMMUNICATION_ID, [
            'default' => ['bronze', 'bronze', 'silver'],
            '001' => ['gold', 'silver'],
            '002' => [],
        ]);
        $fixture->setUnobtainable(self::NP_COMMUNICATION_ID, 2);
        $fixture->execute("UPDATE trophy_group SET bronze = 2 WHERE group_id = 'default'");
        $fixture->execute("UPDATE trophy_group SET gold = 1, silver = 1 WHERE group_id = '001'");
        $fixture->execute("UPDATE trophy SET progress_target_value = 10 WHERE name = 'gold 3'");
        $fixture->execute(
            'UPDATE trophy_meta SET rarity_percent = 12.5 WHERE trophy_id = ?',
            [$fixture->trophyId(self::NP_COMMUNICATION_ID, 1)]
        );
        $fixture->addPlayer(self::ACCOUNT_ID);
        $fixture->earn(self::NP_COMMUNICATION_ID, self::ACCOUNT_ID, [
            0 => '2026-01-05 00:00:00',
            2 => '2026-01-01 00:00:00',
            3 => null,
            4 => '2026-01-02 00:00:00',
        ]);
        $fixture->execute(
            'UPDATE trophy_earned SET progress = 5, earned = 0 WHERE trophy_id = ?',
            [$fixture->trophyId(self::NP_COMMUNICATION_ID, 3)]
        );
        $fixture->earn(self::NP_COMMUNICATION_ID, self::OTHER_ACCOUNT_ID, [1 => '2026-01-01 00:00:00']);

        return new GameTrophyService($database);
    }

    /**
     * @param list<PlayerTrophyGroup> $groups
     *
     * @return array<string, array{array<string, bool>, ?list<int>}>
     */
    private static function summarize(array $groups): array
    {
        $summary = [];

        foreach ($groups as $group) {
            $summary[$group->group->id] = [
                array_combine(
                    array_map(static fn (PlayerTrophy $trophy): string => $trophy->trophy->name, $group->trophies),
                    array_map(static fn (PlayerTrophy $trophy): bool => $trophy->isEarned, $group->trophies)
                ),
                $group->progress === null ? null : [
                    $group->progress->trophies->bronze,
                    $group->progress->trophies->gold,
                    $group->progress->percent,
                ],
            ];
        }

        return $summary;
    }
}
