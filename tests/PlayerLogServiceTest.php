<?php

declare(strict_types=1);

use PSN100\PlayerLogFilter;
use PSN100\PlayerLogService;
use PSN100\PlayerTrophy;

require_once __DIR__ . '/TestCase.php';

final class PlayerLogServiceTest extends TestCase
{
    private const int ACCOUNT_ID = 100;

    private PDO $database;

    private PlayerLogService $service;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->exec(
            'CREATE TABLE trophy_title (id INTEGER, np_communication_id TEXT, name TEXT, icon_url TEXT, platform TEXT);
            CREATE TABLE trophy_title_meta (np_communication_id TEXT, status INTEGER, region TEXT);
            CREATE TABLE trophy (id INTEGER, np_communication_id TEXT, type TEXT, name TEXT, detail TEXT, icon_url TEXT,
                progress_target_value INTEGER, reward_name TEXT, reward_image_url TEXT);
            CREATE TABLE trophy_meta (trophy_id INTEGER, rarity_percent REAL, in_game_rarity_percent REAL,
                status INTEGER);
            CREATE TABLE trophy_earned (trophy_id INTEGER, account_id INTEGER, earned_date TEXT, progress INTEGER,
                earned INTEGER);
            CREATE TABLE trophy_title_player (np_communication_id TEXT, account_id INTEGER, bronze INTEGER,
                silver INTEGER, gold INTEGER, platinum INTEGER);'
        );
        // Game 3 is merged, trophy 4 is unobtainable, trophy 5 is not earned.
        $this->database->exec(
            "INSERT INTO trophy_title VALUES (1, 'NP1', 'Game 1', 'g1.png', 'PS4'), (2, 'NP2', 'Game 2', 'g2.png', 'PS5'),
                (3, 'NP3', 'Game 3', 'g3.png', 'PS5');
            INSERT INTO trophy_title_meta VALUES ('NP1', 0, NULL), ('NP2', 0, NULL), ('NP3', 2, NULL);
            INSERT INTO trophy_meta VALUES (1, 50, 5, 0), (2, 10, 90, 0), (3, 30, 40, 0), (4, 1, 1, 1), (5, 2, 2, 0),
                (6, 3, 3, 0);
            INSERT INTO trophy_earned VALUES
                (1, 100, '2026-01-01 00:00:00', 7, 1), (2, 100, '2026-01-02 00:00:00', NULL, 1),
                (3, 100, '2026-01-03 00:00:00', 9, 1), (4, 100, '2026-01-04 00:00:00', NULL, 1),
                (5, 100, NULL, 3, 0), (6, 100, '2026-01-05 00:00:00', NULL, 1),
                (1, 200, '2026-02-01 00:00:00', 99, 1);
            INSERT INTO trophy_title_player VALUES ('NP1', 100, 2, 0, 0, 0), ('NP2', 100, 1, 0, 0, 0),
                ('NP3', 100, 1, 0, 0, 0), ('NP1', 200, 1, 0, 0, 0);"
        );
        foreach ([1 => 'NP1', 2 => 'NP1', 3 => 'NP2', 4 => 'NP1', 5 => 'NP1', 6 => 'NP3'] as $id => $npId) {
            $this->database->exec(
                "INSERT INTO trophy VALUES ($id, '$npId', 'bronze', 'Trophy $id', 'Detail', 't$id.png', 10, NULL, NULL)"
            );
        }

        $this->service = new PlayerLogService($this->database);
    }

    public function testListsEarnedTrophiesNewestFirst(): void
    {
        $this->assertSame([3, 2, 1], $this->trophyIds());

        $trophies = $this->service->getTrophies(self::ACCOUNT_ID, PlayerLogFilter::fromArray([]), 2, 50);
        $this->assertCount(1, $trophies);
        $this->assertSame('Detail<br><b>10/10</b>', $trophies[0]->renderDetails());
        $this->assertSame('2026-01-01 00:00:00', $trophies[0]->earnedDate);
    }

    public function testSortsAndPagesTheSameWayAsTheCount(): void
    {
        $this->assertSame([2, 3, 1], $this->trophyIds(['sort' => 'rarity']));
        $this->assertSame([1, 3, 2], $this->trophyIds(['sort' => 'in-game-rarity']));
        $this->assertSame([3], $this->trophyIds(['sort' => 'rarity'], 1, 1));
        $this->assertSame(3, $this->service->countTrophies(self::ACCOUNT_ID, PlayerLogFilter::fromArray([])));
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

    public function testFiltersByPlatform(): void
    {
        $this->assertSame([3], $this->trophyIds(['ps5' => 'true']));
        $this->assertSame([3, 2, 1], $this->trophyIds(['ps5' => 'true', 'ps4' => 'true']));

        $ps4 = PlayerLogFilter::fromArray(['ps4' => 'true']);
        $this->assertSame(2, $this->service->countTrophies(self::ACCOUNT_ID, $ps4));
    }

    public function testCountsZeroForAPlayerWithoutGames(): void
    {
        $this->assertSame(0, $this->service->countTrophies(300, PlayerLogFilter::fromArray([])));
    }

    /**
     * @param array<string, mixed> $parameters
     * @return list<int>
     */
    private function trophyIds(array $parameters = [], int $offset = 0, int $limit = 50): array
    {
        return array_map(
            static fn (PlayerTrophy $trophy): int => $trophy->trophy->id,
            $this->service->getTrophies(self::ACCOUNT_ID, PlayerLogFilter::fromArray($parameters), $offset, $limit)
        );
    }
}
