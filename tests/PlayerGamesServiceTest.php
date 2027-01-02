<?php

declare(strict_types=1);

use PSN100\Platform;
use PSN100\Player;
use PSN100\PlayerGame;
use PSN100\PlayerGamesFilter;
use PSN100\PlayerGamesService;
use PSN100\PlayerGamesSort;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerGamesServiceTest extends MysqlTestCase
{
    private const int PLAYER = 42;
    private const int OTHER_PLAYER = 43;

    private PlayerGamesService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlayerGamesService($this->database);
    }

    public function testFiltersOnStatusProgressAndPlatform(): void
    {
        $this->addGame('NPWR001', platform: 'PS4, PS5');
        $this->addGame('NPWR002', platform: 'PS4', status: 2);
        $this->addGame('NPWR003', platform: 'PS5');
        $this->addGame('NPWR004', platform: 'PS4');
        $this->play('NPWR001', ['progress' => 100]);
        $this->play('NPWR002', ['progress' => 100]);
        $this->play('NPWR003', ['progress' => 100]);
        $this->play('NPWR004', ['progress' => 99]);

        $this->assertSame(['NPWR001', 'NPWR003', 'NPWR004'], $this->findGames([]), 'All but the merged game.');
        $this->assertSame(['NPWR001', 'NPWR003'], $this->findGames(['completed' => '1']));
        $this->assertSame(['NPWR004'], $this->findGames(['uncompleted' => '1']));
        $this->assertSame(['NPWR001'], $this->findGames(['completed' => '1', Platform::Ps4->value => '1']));
    }

    public function testListsNoGamesOfThePlayersWhoseTrophiesAreNotShown(): void
    {
        $this->addGame('NPWR001');
        $this->play('NPWR001', []);

        foreach (PlayerStatus::cases() as $status) {
            $this->assertCount($status->isRestricted() ? 0 : 1, $this->getGames([], $status));
        }
    }

    public function testAPageAfterTheLastOneIsTheLastOne(): void
    {
        foreach (range(1, 51) as $number) {
            $this->addGame(sprintf('NPWR%03d', $number));
            $this->play(sprintf('NPWR%03d', $number), []);
        }

        $player = new Player(self::PLAYER, 'Player');
        $filter = PlayerGamesFilter::fromQuery(['sort' => PlayerGamesSort::Name->value]);
        $paginator = $this->service->createPaginator($player, $filter, 9);

        $this->assertSame([2, 51], [$paginator->getCurrentPage(), $paginator->getTotalCount()]);
        $this->assertSame(['NPWR051'], $this->names($this->service->getGames($player, $filter, $paginator)));
    }

    public function testThePagesTogetherListEveryGameOnceInEveryOrder(): void
    {
        foreach (range(1, 110) as $number) {
            $this->addGame(sprintf('NPWR%03d', $number));
            $this->play(sprintf('NPWR%03d', $number), []);
        }

        $this->database->exec("UPDATE trophy_title SET name = 'The Same Name'");
        $player = new Player(self::PLAYER, 'Player');

        foreach (PlayerGamesSort::cases() as $sort) {
            $filter = PlayerGamesFilter::fromQuery(['sort' => $sort->value, 'search' => 'same name']);
            $listed = [];

            foreach ([1, 2, 3] as $page) {
                $paginator = $this->service->createPaginator($player, $filter, $page);
                $games = $this->service->getGames($player, $filter, $paginator);
                array_push($listed, ...array_map(static fn (PlayerGame $game): int => $game->game->id, $games));
            }

            $this->assertCount(110, array_unique($listed), "Some are listed twice when sorted by {$sort->value}.");
        }
    }

    public function testTheHardestAndTheLatestGamesComeFirst(): void
    {
        $this->addGame('GAME1', ['default' => ['bronze']], points: [[20, 1]]);
        $this->addGame('GAME2', ['default' => ['bronze']], points: [[10, 3]]);
        $this->addGame('GAME3', ['default' => ['bronze']], points: [[30, 2]]);
        $this->play('GAME1', ['last_updated_date' => '2026-12-31 10:00:02']);
        $this->play('GAME2', ['last_updated_date' => '2026-12-31 10:00:03']);
        $this->play('GAME3', ['last_updated_date' => '2026-12-31 10:00:01']);

        $expectedNames = [
            [PlayerGamesSort::Date, ['GAME2', 'GAME1', 'GAME3']],
            [PlayerGamesSort::MaxDifficulty, ['GAME2', 'GAME3', 'GAME1']],
            [PlayerGamesSort::MaxRarity, ['GAME3', 'GAME1', 'GAME2']],
        ];
        foreach ($expectedNames as [$sort, $names]) {
            $this->assertSame($names, $this->names($this->getGames(['sort' => $sort->value])), "Sorted by {$sort->value}.");
        }
    }

    public function testBaseFilterFindsGamesWithEveryObtainableTrophyOfTheBaseGame(): void
    {
        $base = ['default' => ['bronze', 'gold', 'platinum'], '001' => ['bronze', 'gold']];
        $this->addGame('BASE_ONLY', $base);
        $this->play('BASE_ONLY', ['bronze' => 1, 'gold' => 1, 'platinum' => 1, 'progress' => 50], [0, 1, 2]);
        $this->addGame('ALL', $base);
        $this->play('ALL', ['bronze' => 2, 'gold' => 2, 'platinum' => 1, 'progress' => 100], [0, 1, 2, 3, 4]);
        // As many trophies of each type as the base game has, but one of them is from the add-on.
        $counts = ['bronze' => 1, 'gold' => 1, 'platinum' => 1, 'progress' => 50];
        $this->addGame('BASE_AND_DLC', $base);
        $this->play('BASE_AND_DLC', $counts, [0, 2, 4], notEarned: [1]);
        $this->play('BASE_AND_DLC', ['progress' => 50], [0, 1, 2], accountId: self::OTHER_PLAYER);
        $this->addGame('NO_PLATINUM', $base);
        $this->play('NO_PLATINUM', ['bronze' => 2, 'gold' => 2, 'progress' => 99], [0, 1, 3, 4]);
        $this->addGame('UNOBTAINABLE', $base, unobtainable: [1]);
        $this->play('UNOBTAINABLE', ['bronze' => 1, 'platinum' => 1, 'progress' => 12], [0, 2]);

        $this->assertSame(['ALL', 'BASE_ONLY', 'UNOBTAINABLE'], $this->findGames(['base' => '1']));
        $this->assertSame(['BASE_ONLY', 'UNOBTAINABLE'], $this->findGames(['base' => '1', 'uncompleted' => '1']));
    }

    public function testRarityPointsAreCountedFromTheEarnedTrophies(): void
    {
        $this->addGame('NPWR001', ['default' => ['bronze', 'bronze', 'silver']], points: [[1, 100], [20, 200], [300, 5]]);
        $this->addGame('NPWR002', ['default' => ['bronze', 'gold']], points: [[50, 7], [500, 70]]);
        $this->addGame('NPWR003', ['default' => ['bronze']], points: [[1000, 1000]]);
        $this->addGame('NPWR004', ['default' => ['bronze', 'silver']], points: [[10, 1], [20, 399]]);
        $this->play('NPWR001', ['bronze' => 2, 'progress' => 50], [0, 1], notEarned: [2]);
        $this->play('NPWR002', ['bronze' => 1, 'progress' => 14], [0]);
        $this->play('NPWR003', []);
        $this->play('NPWR003', ['bronze' => 1, 'progress' => 100], [0], accountId: self::OTHER_PLAYER);
        $this->play('NPWR004', ['bronze' => 1, 'silver' => 1, 'progress' => 100], [0, 1]);

        foreach (PlayerGamesSort::cases() as $sort) {
            if ($sort === PlayerGamesSort::Search) {
                continue;
            }

            $points = [];
            foreach ($this->getGames(['sort' => $sort->value]) as $game) {
                $points[$game->game->name] = [$game->rarityPoints, $game->inGameRarityPoints];
            }
            ksort($points);

            $this->assertSame(
                ['NPWR001' => [21, 300], 'NPWR002' => [50, 7], 'NPWR003' => [0, 0], 'NPWR004' => [30, 400]],
                $points,
                "Sorted by {$sort->value}."
            );
        }

        $this->assertSame(
            ['NPWR002', 'NPWR004', 'NPWR001', 'NPWR003'],
            $this->names($this->getGames(['sort' => PlayerGamesSort::Rarity->value]))
        );
        $this->assertSame(
            ['NPWR004', 'NPWR001', 'NPWR002', 'NPWR003'],
            $this->names($this->getGames(['sort' => PlayerGamesSort::Difficulty->value]))
        );
    }

    public function testAGameHasTheTrophiesAndPointsOfThePlayer(): void
    {
        $this->addGame('NPWR777', platform: 'PS4');
        $this->database->exec('UPDATE trophy_title SET bronze = 2, silver = 3, gold = 4, platinum = 1');
        $this->database->exec('UPDATE trophy_title_meta SET rarity_points = 654, in_game_rarity_points = 222');
        $this->play('NPWR777', [
            'bronze' => 1,
            'silver' => 2,
            'gold' => 3,
            'platinum' => 1,
            'progress' => 100,
            'last_updated_date' => '2024-03-10 12:34:56',
            'first_trophy_date' => '2024-03-01 10:00:00',
            'last_trophy_date' => '2024-03-05 11:12:13',
        ]);

        $games = $this->getGames([]);

        $this->assertCount(1, $games);
        $game = $games[0];
        $this->assertSame('NPWR777', $game->game->name);
        $this->assertSame([1, 2, 3, 1], array_values((array) $game->progress->trophies));
        $this->assertSame([2, 3, 4, 1], array_values((array) $game->maxTrophies));
        $this->assertTrue($game->progress->isCompleted());
        $this->assertSame('2024-03-10 12:34:56', $game->lastUpdatedDate);
        $this->assertSame(
            [
                // 1*15 + 2*30 + 3*90 + 1*300 of 2*15 + 3*30 + 4*90 + 1*300
                'Trophy' => [645, 780],
                'Rarity' => [0, 654],
                'Difficulty' => [0, 222],
            ],
            $game->getPoints()
        );
        $this->assertSame('Completed in 4 days and 1 hours', $game->completionLabel);
    }

    public function testOnlyACompletedGameTellsHowLongItTook(): void
    {
        $games = [
            ['2024-01-01 00:00:00', '2025-03-05 06:07:08', 100, 'Completed in 1 years and 2 months'],
            ['2024-01-01 00:00:00', '2025-03-05 06:07:08', 99, null],
            ['2024-01-01 00:00:00', '2024-01-01 00:00:00', 100, null],
            [null, null, 100, null],
        ];

        foreach ($games as $index => [$firstTrophy, $lastTrophy, $progress, $expected]) {
            $this->addGame("NPWR00{$index}");
            $this->play("NPWR00{$index}", [
                'progress' => $progress,
                'first_trophy_date' => $firstTrophy,
                'last_trophy_date' => $lastTrophy,
            ]);
            $labels[] = $expected;
        }

        $this->assertSame($labels, array_column($this->getGames(['sort' => PlayerGamesSort::Name->value]), 'completionLabel'));
    }

    public function testTheBestMatchesOfASearchComeFirst(): void
    {
        $names = [
            'Racer',
            'A Final Fantasy',
            'The Final Fantasy VII',
            'FINAL FANTASY VII REMAKE',
            'Final Fantasy VII',
            'A Final Fantasy VII',
        ];
        foreach ($names as $index => $name) {
            $this->addGame("NPWR00{$index}");
            $this->play("NPWR00{$index}", []);
            $this->fixture->execute('UPDATE trophy_title SET name = ? WHERE name = ?', [$name, "NPWR00{$index}"]);
        }

        $this->assertSame(
            [
                'Final Fantasy VII',
                'FINAL FANTASY VII REMAKE',
                'A Final Fantasy VII',
                'The Final Fantasy VII',
                'A Final Fantasy',
            ],
            $this->names($this->getGames(['search' => 'final fantasy 7']))
        );
    }

    /**
     * @param array<string, list<string>> $groups trophy types by group id; trophies are numbered from 0
     * @param list<int> $unobtainable trophy numbers
     * @param list<array{0: int, 1: int}> $points rarity and difficulty points by trophy number
     */
    private function addGame(
        string $npCommunicationId,
        array $groups = [],
        string $platform = 'PS5',
        int $status = 0,
        array $unobtainable = [],
        array $points = [],
    ): void {
        $this->fixture->addGame($npCommunicationId, ['platform' => $platform], [
            'status' => $status,
            'rarity_points' => array_sum(array_column($points, 0)),
            'in_game_rarity_points' => array_sum(array_column($points, 1)),
        ]);
        $number = 0;

        foreach ($groups as $groupId => $types) {
            $counts = [];

            foreach ($types as $type) {
                $isObtainable = !in_array($number, $unobtainable, true);
                $counts[$type] = ($counts[$type] ?? 0) + (int) $isObtainable;
                $this->fixture->addTrophy($npCommunicationId, (string) $groupId, $number, $type, meta: [
                    'status' => (int) !$isObtainable,
                    'rarity_point' => $points[$number][0] ?? 0,
                    'in_game_rarity_point' => $points[$number][1] ?? 0,
                ]);
                $number++;
            }

            $this->fixture->insert('trophy_group', [
                'np_communication_id' => $npCommunicationId,
                'group_id' => (string) $groupId,
                'name' => (string) $groupId,
                ...$counts,
            ]);
        }
    }

    /**
     * @param array<string, int|string|null> $progress columns of trophy_title_player
     * @param list<int> $earned trophy numbers
     * @param list<int> $notEarned trophy numbers with saved progress
     */
    private function play(
        string $npCommunicationId,
        array $progress,
        array $earned = [],
        array $notEarned = [],
        int $accountId = self::PLAYER,
    ): void {
        $this->fixture->addProgress($npCommunicationId, (string) $accountId, $progress);

        foreach ([...$earned, ...$notEarned] as $number) {
            $this->fixture->insert('trophy_earned', [
                'trophy_id' => $this->fixture->trophyId($npCommunicationId, $number),
                'account_id' => $accountId,
                'earned' => (int) in_array($number, $earned, true),
            ]);
        }
    }

    /**
     * @param array<string, string> $query
     * @return list<PlayerGame>
     */
    private function getGames(array $query, PlayerStatus $status = PlayerStatus::NORMAL): array
    {
        $player = new Player(self::PLAYER, 'Player', $status);
        $filter = PlayerGamesFilter::fromQuery($query);
        $paginator = $this->service->createPaginator($player, $filter, 1);
        $games = $this->service->getGames($player, $filter, $paginator);
        $this->assertSame(count($games), $paginator->getTotalCount());

        return $games;
    }

    /**
     * @param array<string, string> $query
     * @return list<string> names
     */
    private function findGames(array $query): array
    {
        return $this->names($this->getGames($query + ['sort' => PlayerGamesSort::Name->value]));
    }

    /**
     * @param list<PlayerGame> $games
     * @return list<string>
     */
    private function names(array $games): array
    {
        return array_map(static fn (PlayerGame $game): string => $game->game->name, $games);
    }
}
