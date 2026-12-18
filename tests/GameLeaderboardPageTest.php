<?php

declare(strict_types=1);

use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\GameHeaderService;
use PSN100\GameLeaderboardPage;
use PSN100\GameLeaderboardService;

require_once __DIR__ . '/TestCase.php';

final class GameLeaderboardPageTest extends TestCase
{
    private PDO $database;

    private GameLeaderboardService $leaderboardService;

    private GameHeaderService $headerService;

    protected function setUp(): void
    {
        $database = new Pdo\Sqlite('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // MySQL's TO_SECONDS counts from year 0; any fixed origin orders the same.
        $database->createFunction(
            'TO_SECONDS',
            static fn (?string $date): ?int => $date === null ? null : strtotime($date . ' UTC'),
            1
        );
        $this->database = $database;
        $this->database->exec(
            <<<'SQL'
            CREATE TABLE trophy_title (
                id INTEGER PRIMARY KEY,
                np_communication_id TEXT NOT NULL,
                name TEXT NOT NULL,
                detail TEXT NOT NULL DEFAULT '',
                icon_url TEXT NOT NULL DEFAULT '',
                platform TEXT NOT NULL DEFAULT 'PS4',
                bronze INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                platinum INTEGER NOT NULL DEFAULT 0,
                set_version TEXT NOT NULL DEFAULT '01.00'
            );

            CREATE TABLE trophy_title_meta (
                np_communication_id TEXT PRIMARY KEY,
                message TEXT,
                status INTEGER NOT NULL DEFAULT 0,
                recent_players INTEGER NOT NULL DEFAULT 0,
                owners_completed INTEGER NOT NULL DEFAULT 0,
                owners INTEGER NOT NULL DEFAULT 0,
                difficulty INTEGER NOT NULL DEFAULT 0,
                psnprofiles_id TEXT,
                parent_np_communication_id TEXT,
                region TEXT,
                rarity_points INTEGER NOT NULL DEFAULT 0,
                in_game_rarity_points INTEGER NOT NULL DEFAULT 0,
                obsolete_ids TEXT
            );

            CREATE TABLE player (
                account_id TEXT PRIMARY KEY,
                online_id TEXT NOT NULL,
                avatar_url TEXT NOT NULL DEFAULT '',
                country TEXT NOT NULL DEFAULT 'us',
                status INTEGER NOT NULL DEFAULT 0,
                trophy_count_npwr INTEGER NOT NULL DEFAULT 0,
                trophy_count_sony INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE player_ranking (
                account_id TEXT PRIMARY KEY,
                ranking INTEGER NOT NULL
            );

            CREATE TABLE trophy_title_player (
                np_communication_id TEXT NOT NULL,
                account_id TEXT NOT NULL,
                bronze INTEGER NOT NULL DEFAULT 0,
                silver INTEGER NOT NULL DEFAULT 0,
                gold INTEGER NOT NULL DEFAULT 0,
                platinum INTEGER NOT NULL DEFAULT 0,
                progress INTEGER NOT NULL DEFAULT 0,
                last_updated_date TEXT NOT NULL DEFAULT '2024-01-01',
                first_trophy_date TEXT,
                last_trophy_date TEXT
            );
            SQL
        );

        $this->insertGame(1, 'NPWR00001_00', 'Example Game');
        $this->leaderboardService = new GameLeaderboardService($this->database);
        $this->headerService = new readonly class extends GameHeaderService {
            public function __construct()
            {
            }

            public function buildHeaderData(GameDetails $game): GameHeaderData
            {
                return new GameHeaderData(null, [], 0, [], null);
            }
        };
    }

    public function testPageIsClampedWhenRequestedPageExceedsTotalPages(): void
    {
        $this->insertLeaderboardPlayer('player-1', 'PlayerOne', 100);
        $this->insertLeaderboardPlayer('player-2', 'PlayerTwo', 90);
        $this->insertLeaderboardPlayer('player-3', 'PlayerThree', 80);

        $page = GameLeaderboardPage::create(
            $this->leaderboardService,
            $this->headerService,
            1,
            null,
            ['page' => '999']
        );

        $this->assertSame(1, $page->getPage());
        $this->assertSame(1, $page->getTotalPagesCount());
        $this->assertSame(0, $page->getOffset());
        $this->assertSame(3, $page->getTotalPlayers());
        $this->assertCount(3, $page->getRows());
        $this->assertSame('PlayerOne', $page->getRows()[0]->getOnlineId());
    }

    public function testOutOfRangePageReturnsLastPageResults(): void
    {
        for ($index = 1; $index <= 55; $index++) {
            $this->insertLeaderboardPlayer(
                sprintf('player-%02d', $index),
                sprintf('Player%02d', $index),
                $index
            );
        }

        $page = GameLeaderboardPage::create(
            $this->leaderboardService,
            $this->headerService,
            1,
            null,
            ['page' => '5']
        );

        $this->assertSame(2, $page->getPage());
        $this->assertSame(2, $page->getTotalPagesCount());
        $this->assertSame(50, $page->getOffset());
        $this->assertSame(55, $page->getTotalPlayers());
        $this->assertCount(5, $page->getRows());
        $this->assertSame('Player05', $page->getRows()[0]->getOnlineId());
        $this->assertSame('Player01', $page->getRows()[4]->getOnlineId());
    }

    public function testPageDefaultsToOneWhenLeaderboardIsEmpty(): void
    {
        $page = GameLeaderboardPage::create(
            $this->leaderboardService,
            $this->headerService,
            1,
            null,
            ['page' => '10']
        );

        $this->assertSame(1, $page->getPage());
        $this->assertSame(0, $page->getTotalPagesCount());
        $this->assertSame(0, $page->getOffset());
        $this->assertSame(0, $page->getTotalPlayers());
        $this->assertCount(0, $page->getRows());
    }

    private function insertGame(int $id, string $npCommunicationId, string $name): void
    {
        $titleStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_title (
                id,
                np_communication_id,
                name
            ) VALUES (
                :id,
                :np_communication_id,
                :name
            )
            SQL
        );
        $titleStatement->execute([
            ':id' => $id,
            ':np_communication_id' => $npCommunicationId,
            ':name' => $name,
        ]);

        $metaStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_title_meta (
                np_communication_id
            ) VALUES (
                :np_communication_id
            )
            SQL
        );
        $metaStatement->execute([
            ':np_communication_id' => $npCommunicationId,
        ]);
    }

    public function testFastestSortRanksPlayersAtHundredPercentByCompletionTime(): void
    {
        $this->insertLeaderboardPlayer('player-1', 'TwoDays', 100);
        $this->setTrophyDates('player-1', '2024-03-01 10:00:00', '2024-03-03 10:00:00');
        $this->insertLeaderboardPlayer('player-2', 'TwoHours', 100);
        $this->setTrophyDates('player-2', '2024-05-01 10:00:00', '2024-05-01 12:00:00');
        $this->insertLeaderboardPlayer('player-3', 'NotDone', 90);
        $this->setTrophyDates('player-3', '2024-05-01 10:00:00', '2024-05-01 10:10:00');
        $this->insertLeaderboardPlayer('player-4', 'NoDates', 100);
        $this->insertLeaderboardPlayer('player-5', 'TwoHoursLater', 100);
        $this->setTrophyDates('player-5', '2024-06-01 10:00:00', '2024-06-01 12:00:00');

        $page = GameLeaderboardPage::create(
            $this->leaderboardService,
            $this->headerService,
            1,
            null,
            ['sort' => 'fastest', 'page' => '1']
        );

        $this->assertSame(3, $page->getTotalPlayers());
        $this->assertSame(
            ['TwoHours', 'TwoHoursLater', 'TwoDays'],
            array_map(static fn ($row): string => $row->getOnlineId(), $page->getRows())
        );
        $this->assertSame('2 hours', $page->getRows()[0]->getCompletionTime());
        $this->assertSame('2 days', $page->getRows()[2]->getCompletionTime());
        $this->assertSame('2024-03-03 10:00:00', $page->getRows()[2]->getLastTrophyDate());
        $this->assertSame(['sort' => 'fastest', 'page' => 2], $page->getFilter()->withPage(2));
    }

    public function testProgressSortStillListsPlayersWithoutTrophyDates(): void
    {
        $this->insertLeaderboardPlayer('player-1', 'NoDates', 100);
        $this->insertLeaderboardPlayer('player-2', 'Partial', 40);

        $page = GameLeaderboardPage::create(
            $this->leaderboardService,
            $this->headerService,
            1,
            null,
            ['sort' => 'unknown']
        );

        $this->assertSame(2, $page->getTotalPlayers());
        $this->assertSame('NoDates', $page->getRows()[0]->getOnlineId());
        $this->assertSame(null, $page->getRows()[0]->getCompletionTime());
    }

    private function setTrophyDates(string $accountId, string $firstTrophyDate, string $lastTrophyDate): void
    {
        $statement = $this->database->prepare(
            'UPDATE trophy_title_player SET first_trophy_date = :first, last_trophy_date = :last
            WHERE account_id = :account_id'
        );
        $statement->execute([
            ':first' => $firstTrophyDate,
            ':last' => $lastTrophyDate,
            ':account_id' => $accountId,
        ]);
    }

    private function insertLeaderboardPlayer(string $accountId, string $onlineId, int $progress): void
    {
        $playerStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player (
                account_id,
                online_id
            ) VALUES (
                :account_id,
                :online_id
            )
            SQL
        );
        $playerStatement->execute([
            ':account_id' => $accountId,
            ':online_id' => $onlineId,
        ]);

        $rankingStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO player_ranking (
                account_id,
                ranking
            ) VALUES (
                :account_id,
                :ranking
            )
            SQL
        );
        $rankingStatement->execute([
            ':account_id' => $accountId,
            ':ranking' => 1,
        ]);

        $progressStatement = $this->database->prepare(
            <<<'SQL'
            INSERT INTO trophy_title_player (
                np_communication_id,
                account_id,
                progress
            ) VALUES (
                :np_communication_id,
                :account_id,
                :progress
            )
            SQL
        );
        $progressStatement->execute([
            ':np_communication_id' => 'NPWR00001_00',
            ':account_id' => $accountId,
            ':progress' => $progress,
        ]);
    }
}
