<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Platform;
use PSN100\PlatformFilter;
use PSN100\Player;
use PSN100\PlayerLogService;
use PSN100\PlayerLogSort;
use PSN100\PlayerStatus;
use PSN100\PlayerTrophy;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerLogServiceTest extends MysqlTestCase
{
    private PlayerLogService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR00001_00', ['platform' => 'PS4']);
        $this->fixture->addGame('NPWR00002_00', ['platform' => 'PS5']);
        $this->service = new PlayerLogService($this->database);
    }

    public function testEveryViewListsTheTrophiesTheCountCounts(): void
    {
        $this->fixture->addGame('NPWR00003_00', [], ['status' => GameAvailabilityStatus::MERGED->value]);
        $this->fixture->addGame('NPWR00004_00');
        // Game, rarity, difficulty and date. Trophies 1 and 2 have the same date, 4 is unobtainable, 5 is only
        // started, 6 is in a merged game and 7 is in a game that the player has hidden since.
        $trophies = [
            1 => ['NPWR00001_00', 5, 50, '2026-01-02'],
            2 => ['NPWR00001_00', 5, 40, '2026-01-02'],
            3 => ['NPWR00002_00', 1, 60, '2026-01-01'],
            4 => ['NPWR00001_00', 1, 1, '2026-01-03'],
            5 => ['NPWR00001_00', 1, 1, null],
            6 => ['NPWR00003_00', 1, 1, '2026-01-04'],
            7 => ['NPWR00004_00', 1, 1, '2026-01-06'],
        ];
        foreach ($trophies as $id => [$npCommunicationId, $rarity, $difficulty, $date]) {
            $meta = ['rarity_percent' => $rarity, 'in_game_rarity_percent' => $difficulty, 'status' => (int) ($id === 4)];
            $this->fixture->addTrophy($npCommunicationId, 'default', $id, 'bronze', ['id' => $id], $meta);
            $this->addEarned($id, 42, $date, (int) ($id !== 5));
        }
        $this->addEarned(3, 43, '2026-01-05');
        $this->fixture->addProgress('NPWR00001_00', '42', ['bronze' => 2]);
        $this->fixture->addProgress('NPWR00002_00', '42', ['bronze' => 1]);
        $this->fixture->addProgress('NPWR00003_00', '42', ['bronze' => 1]);
        $this->fixture->addProgress('NPWR00002_00', '43', ['bronze' => 1]);
        $expected = [
            PlayerLogSort::Date->value => [[1, 2, 3], [1, 2], [3]],
            PlayerLogSort::Rarity->value => [[3, 1, 2], [1, 2], [3]],
            PlayerLogSort::Difficulty->value => [[2, 1, 3], [2, 1], [3]],
        ];

        foreach (PlayerLogSort::cases() as $sort) {
            foreach ([[], [Platform::Ps4], [Platform::Ps5]] as $index => $platforms) {
                $filter = new PlatformFilter($platforms);
                $listed = $this->getTrophyIds(platforms: $filter, sort: $sort);

                // MySQL only warns about a hint that names a missing table or index, and then ignores it.
                $this->assertSame([], $this->database->query('SHOW WARNINGS')->fetchAll());
                $this->assertSame($expected[$sort->value][$index], $listed);
                $this->assertSame(count($listed), $this->service->countTrophies(self::createPlayer(), $filter));
            }
        }
    }

    public function testATrophyHasTheDateAndTheProgressOfThePlayer(): void
    {
        $columns = ['id' => 1, 'detail' => 'Detail', 'progress_target_value' => 10];
        $this->fixture->addTrophy('NPWR00001_00', 'default', 1, 'bronze', $columns);
        $this->fixture->addProgress('NPWR00001_00', '42', ['bronze' => 1]);
        $this->addEarned(1, 42, '2026-01-01 02:03:04');

        $trophy = $this->service->getTrophies(self::createPlayer(), new PlatformFilter(), PlayerLogSort::Date)[0];

        $this->assertSame('Detail<br><b>10/10</b>', $trophy->renderDetails());
        $this->assertSame('2026-01-01 02:03:04', $trophy->earnedDate);
    }

    public function testListsFiftyTrophiesButCountsThemAll(): void
    {
        foreach (range(101, 160) as $id) {
            $this->fixture->addTrophy('NPWR00002_00', 'default', $id, 'bronze', ['id' => $id]);
            $this->addEarned($id, 42, '2026-01-01');
        }
        $this->fixture->addProgress('NPWR00002_00', '42', ['bronze' => 60]);

        $this->assertSame(range(101, 150), $this->getTrophyIds());
        $this->assertSame(60, $this->service->countTrophies(self::createPlayer(), new PlatformFilter()));
    }

    public function testReadsOnlyIndexedColumnsFromTrophyEarned(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/PlayerLogService.php');
        preg_match_all('/\bte\.(\w+)/', $source, $matches);
        $columns = array_values(array_unique($matches[1]));
        sort($columns);

        // The columns of idx_te_account_trophy in database/psn100.sql.
        $this->assertSame(['account_id', 'earned', 'earned_date', 'trophy_id'], $columns);
    }

    public function testThereIsNoLogWithoutGamesOrWhenTheTrophiesAreNotShown(): void
    {
        $this->fixture->addTrophy('NPWR00001_00', 'default', 1, 'bronze', ['id' => 1]);
        $this->fixture->addProgress('NPWR00001_00', '42', ['bronze' => 1]);
        $this->addEarned(1, 42, '2026-01-01');
        $players = [new Player(400, 'Without games')];

        foreach (PlayerStatus::cases() as $status) {
            if ($status->isRestricted()) {
                $players[] = self::createPlayer($status);
            }
        }

        $this->assertSame([1], $this->getTrophyIds());

        foreach ($players as $player) {
            $this->assertSame([], $this->getTrophyIds($player));
            $this->assertSame(0, $this->service->countTrophies($player, new PlatformFilter()));
        }
    }

    private static function createPlayer(PlayerStatus $status = PlayerStatus::NORMAL): Player
    {
        return new Player(42, 'Player', $status);
    }

    private function addEarned(int $trophyId, int $accountId, ?string $date, int $earned = 1): void
    {
        $this->fixture->insert('trophy_earned', [
            'trophy_id' => $trophyId,
            'account_id' => $accountId,
            'earned_date' => $date,
            'earned' => $earned,
        ]);
    }

    /**
     * @return list<int>
     */
    private function getTrophyIds(
        ?Player $player = null,
        PlatformFilter $platforms = new PlatformFilter(),
        PlayerLogSort $sort = PlayerLogSort::Date,
    ): array {
        return array_map(
            static fn (PlayerTrophy $trophy): int => $trophy->trophy->id,
            $this->service->getTrophies($player ?? self::createPlayer(), $platforms, $sort)
        );
    }
}
