<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Paginator;
use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerAdvisorService;
use PSN100\PlayerStatus;
use PSN100\PlayerTrophy;
use PSN100\RarityScale;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerAdvisorServiceTest extends MysqlTestCase
{
    private const int ACCOUNT_ID = 42;

    private PlayerAdvisorService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PlayerAdvisorService($this->database);
    }

    public function testListsTheTrophiesThatAreLeftAndCountsThem(): void
    {
        // Trophy 2 is earned, 3 is started and 4 is unobtainable.
        $this->addGame('NPWR00001_00', [1 => 5.0, 2 => 50.0, 3 => 25.0, 4 => 1.0], ['bronze' => 1, 'progress' => 33]);
        $this->addGame('NPWR00002_00', [5 => 9.0], status: GameAvailabilityStatus::MERGED);
        $this->addGame('NPWR00003_00', [6 => 9.0], ['progress' => 100]);
        $this->addGame('NPWR00004_00', [7 => 9.0], ['progress' => 99], 'PS4');
        $this->fixture->setUnobtainable('NPWR00001_00', 3);
        $this->fixture->execute("UPDATE trophy_title SET bronze = 3 WHERE np_communication_id = 'NPWR00001_00'");
        $this->fixture->execute('UPDATE trophy SET progress_target_value = 100 WHERE id = 3');
        $this->addEarned(2, self::ACCOUNT_ID);
        $this->addEarned(3, self::ACCOUNT_ID, ['progress' => 25, 'earned' => 0]);
        $this->addEarned(1, 43);

        $trophies = $this->getTrophies(new PlatformFilter([Platform::Ps5]));

        // MySQL only warns about a hint that names a missing index, and then ignores it.
        $this->assertSame([], $this->database->query('SHOW WARNINGS')->fetchAll());
        $this->assertSame([3, 1], self::getIds($trophies));
        $this->assertSame([25, 100], [$trophies[0]->progress, $trophies[0]->trophy->progressTarget]);
        $this->assertSame('NPWR00001_00', $trophies[0]->trophy->game->name);
        $this->assertSame([3, 7, 1], self::getIds($this->getTrophies()));
        $this->assertSame(
            [3, 2, 1],
            array_map(
                fn (array $platforms): int => $this->countTrophies(new PlatformFilter($platforms)),
                [[], [Platform::Ps5], [Platform::Ps4]]
            )
        );
    }

    public function testTheMostCommonTrophiesComeFirstAndThenThoseInTheLatestGames(): void
    {
        $this->addGame('NPWR00001_00', [1 => 15.0], ['last_updated_date' => '2024-01-02 08:00:00']);
        $this->addGame('NPWR00002_00', [2 => 20.0], ['last_updated_date' => '2024-01-01 09:00:00']);
        $this->addGame('NPWR00003_00', [3 => 15.0], ['last_updated_date' => '2024-01-03 07:00:00']);

        $this->assertSame([2, 3, 1], self::getIds($this->getTrophies()));
    }

    public function testTheEasiestTrophiesComeFirstWhenSortedByDifficulty(): void
    {
        $this->addGame('NPWR00001_00', [1 => 30.0, 2 => 10.0, 3 => 5.0]);
        $this->fixture->execute('UPDATE trophy_meta SET in_game_rarity_percent = ELT(trophy_id, 5, 25, 15)');

        $trophies = $this->getTrophies(scale: RarityScale::Difficulty);

        $this->assertSame([2, 3, 1], self::getIds($trophies));
        $this->assertSame(25.0, $trophies[0]->trophy->inGameRarityPercent);
    }

    public function testPagesDoNotOverlapWhenTrophiesShareRarityAndDate(): void
    {
        $this->addGame('NPWR00001_00', [4 => 5.0, 2 => 5.0, 3 => 5.0, 1 => 5.0]);

        $this->assertSame([1, 2], self::getIds($this->getTrophies(paginator: new Paginator(1, 4, 2))));
        $this->assertSame([3, 4], self::getIds($this->getTrophies(paginator: new Paginator(2, 4, 2))));
    }

    public function testAPageAfterTheLastOneIsTheLastOne(): void
    {
        $this->addGame('NPWR00001_00', array_map(floatval(...), array_combine(range(1, 55), range(1, 55))));
        $paginator = $this->service->createPaginator(self::createPlayer(), new PlatformFilter(), 5);

        $this->assertSame([2, 2], [$paginator->getCurrentPage(), $paginator->getLastPage()]);
        $this->assertSame([5, 4, 3, 2, 1], self::getIds($this->getTrophies(paginator: $paginator)));
    }

    public function testThePlayersWhoseTrophiesAreNotShownGetNoAdvice(): void
    {
        $this->addGame('NPWR00001_00', [1 => 5.0]);

        foreach (PlayerStatus::cases() as $status) {
            $player = self::createPlayer($status);
            $paginator = $this->service->createPaginator($player, new PlatformFilter(), 1);
            $trophies = $this->service->getTrophies($player, new PlatformFilter(), RarityScale::Rarity, $paginator);

            $this->assertSame($status->isRestricted() ? 0 : 1, $paginator->getTotalCount());
            $this->assertCount($paginator->getTotalCount(), $trophies);
        }
    }

    public function testReadsOnlyIndexedColumnsOfTrophyEarnedToPickTheTrophies(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/PlayerAdvisorService.php');
        preg_match_all('/\bte\.(\w+)/', $source, $matches);
        $columns = array_values(array_unique($matches[1]));
        sort($columns);

        // All of them are in idx_te_account_trophy in database/psn100.sql.
        $this->assertSame(['account_id', 'earned', 'trophy_id'], $columns);
        $this->assertStringContainsString('/*+ JOIN_INDEX(te idx_te_account_trophy) */', $source);
    }

    /**
     * Adds a game that the player has started, without any earned trophies.
     *
     * @param array<int, float> $rarities of the trophies, by their ids
     * @param array<string, int|string> $progress columns of trophy_title_player
     */
    private function addGame(
        string $npCommunicationId,
        array $rarities,
        array $progress = [],
        string $platform = 'PS5',
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
    ): void {
        $this->fixture->addGame(
            $npCommunicationId,
            ['platform' => $platform, 'bronze' => count($rarities)],
            ['status' => $status->value]
        );
        $orderId = 0;

        foreach ($rarities as $trophyId => $rarity) {
            $this->fixture->addTrophy(
                $npCommunicationId,
                'default',
                $orderId++,
                'bronze',
                ['id' => $trophyId],
                ['rarity_percent' => $rarity]
            );
        }

        $this->fixture->addProgress($npCommunicationId, (string) self::ACCOUNT_ID, $progress);
    }

    /**
     * @param array<string, int> $columns
     */
    private function addEarned(int $trophyId, int $accountId, array $columns = ['earned' => 1]): void
    {
        $this->fixture->insert('trophy_earned', ['trophy_id' => $trophyId, 'account_id' => $accountId, ...$columns]);
    }

    private static function createPlayer(PlayerStatus $status = PlayerStatus::NORMAL): Player
    {
        return new Player(self::ACCOUNT_ID, 'Player', $status);
    }

    private function countTrophies(PlatformFilter $platforms): int
    {
        return $this->service->createPaginator(self::createPlayer(), $platforms, 1)->getTotalCount();
    }

    /**
     * @return list<PlayerTrophy>
     */
    private function getTrophies(
        PlatformFilter $platforms = new PlatformFilter(),
        RarityScale $scale = RarityScale::Rarity,
        Paginator $paginator = new Paginator(1, 50, 50),
    ): array {
        return $this->service->getTrophies(self::createPlayer(), $platforms, $scale, $paginator);
    }

    /**
     * @param list<PlayerTrophy> $trophies
     * @return list<int>
     */
    private static function getIds(array $trophies): array
    {
        return array_map(static fn (PlayerTrophy $trophy): int => $trophy->trophy->id, $trophies);
    }
}
