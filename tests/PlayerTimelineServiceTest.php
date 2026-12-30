<?php

declare(strict_types=1);

use PSN100\Player;
use PSN100\PlayerStatus;
use PSN100\PlayerTimelineEntry;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;

final class PlayerTimelineServiceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, name TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, status INTEGER NOT NULL DEFAULT 0)');
        $this->pdo->exec('CREATE TABLE trophy_title_player (np_communication_id TEXT NOT NULL, account_id INTEGER NOT NULL, bronze INTEGER NOT NULL DEFAULT 0, silver INTEGER NOT NULL DEFAULT 0, gold INTEGER NOT NULL DEFAULT 0, platinum INTEGER NOT NULL DEFAULT 0, progress INTEGER NOT NULL DEFAULT 0, last_updated_date TEXT NOT NULL, first_trophy_date TEXT NULL, last_trophy_date TEXT NULL, PRIMARY KEY (np_communication_id, account_id))');
        $this->pdo->exec('CREATE TABLE trophy_group (np_communication_id TEXT NOT NULL, group_id TEXT NOT NULL, name TEXT NOT NULL, bronze INTEGER NOT NULL, silver INTEGER NOT NULL, gold INTEGER NOT NULL, platinum INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, group_id TEXT NOT NULL, type TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy_meta (trophy_id INTEGER PRIMARY KEY, status INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy_earned (trophy_id INTEGER NOT NULL, account_id INTEGER NOT NULL, earned_date TEXT NULL, earned INTEGER NOT NULL)');
    }

    public function testTimelineUsesStoredTrophyDates(): void
    {
        $this->insertTitle(1, 'NPWR00001_00', 'Dated', 0);
        $this->insertTitle(2, 'NPWR00002_00', 'No timestamps', 0);
        $this->insertTitle(3, 'NPWR00003_00', 'Nothing earned', 0);
        $this->insertTitle(4, 'NPWR00004_00', 'Merged child', 2);
        $this->insertTitlePlayer('NPWR00001_00', 7, 3, '2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-03-02 08:00:00');
        $this->insertTitlePlayer('NPWR00002_00', 7, 1, '2023-12-24 18:00:00', null, null);
        $this->insertTitlePlayer('NPWR00003_00', 7, 0, '2024-06-01 00:00:00', null, null);
        $this->insertTitlePlayer('NPWR00004_00', 7, 5, '2024-06-01 00:00:00', '2022-01-01 00:00:00', '2022-01-02 00:00:00');

        $timeline = (new PlayerTimelineService($this->pdo))->getTimelineData(new Player(7, 'Player'), PlayerTimelineView::Games);

        $this->assertTrue($timeline !== null);
        $entries = $timeline->getEntries();
        $this->assertCount(2, $entries);
        $this->assertSame('No timestamps', $entries[0]->getName());
        $this->assertSame('2023-12-24', $entries[0]->getFirstTrophyDate()->format('Y-m-d'));
        $this->assertSame('2023-12-24', $entries[0]->getLastTrophyDate()->format('Y-m-d'));
        $this->assertSame('Dated', $entries[1]->getName());
        $this->assertSame('2024-01-10', $entries[1]->getFirstTrophyDate()->format('Y-m-d'));
        $this->assertSame('2024-03-02', $entries[1]->getLastTrophyDate()->format('Y-m-d'));
        $this->assertSame('2023-12-01', $timeline->getStartDate()->format('Y-m-d'));
        $this->assertSame('2024-04-01', $timeline->getEndDate()->format('Y-m-d'));
    }

    public function testGroupViewSplitsTheGamesIntoTheBaseGameAndItsAddOns(): void
    {
        $this->insertTitle(1, 'NPWR00001_00', 'Game', 0);
        $this->insertTitle(2, 'NPWR00002_00', 'No timestamps', 0);
        $this->insertTitle(3, 'NPWR00003_00', 'Merged child', 2);
        $this->insertTitlePlayer('NPWR00001_00', 7, 3, '2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-05-01 10:00:00');
        $this->insertTitlePlayer('NPWR00001_00', 8, 1, '2020-01-01 00:00:00', '2020-01-01 00:00:00', '2020-01-01 00:00:00');
        // Without add-ons the bar shows the stored progress.
        $this->insertTitlePlayer('NPWR00002_00', 7, 1, '2024-02-02 18:00:00', null, null, 49);
        $this->insertTitlePlayer('NPWR00003_00', 7, 1, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00');
        $this->pdo->exec(
            <<<'SQL'
            INSERT INTO trophy_group VALUES
                ('NPWR00001_00', '001', 'First add-on', 1, 1, 0, 0),
                ('NPWR00001_00', '002', 'Not started', 1, 0, 0, 0),
                ('NPWR00001_00', '003', 'Only an unobtainable trophy', 1, 0, 0, 0),
                ('NPWR00001_00', 'default', 'Base game', 1, 0, 0, 1),
                ('NPWR00002_00', 'default', 'Base game', 2, 0, 0, 0),
                ('NPWR00003_00', 'default', 'Base game', 1, 0, 0, 0);
            INSERT INTO trophy VALUES
                (1, 'NPWR00001_00', 'default', 'bronze'),
                (2, 'NPWR00001_00', 'default', 'platinum'),
                (3, 'NPWR00001_00', '001', 'bronze'),
                (4, 'NPWR00001_00', '001', 'silver'),
                (5, 'NPWR00001_00', '002', 'bronze'),
                (6, 'NPWR00001_00', '003', 'bronze'),
                (7, 'NPWR00001_00', '003', 'bronze'),
                (8, 'NPWR00002_00', 'default', 'bronze'),
                (9, 'NPWR00002_00', 'default', 'bronze'),
                (10, 'NPWR00003_00', 'default', 'bronze');
            INSERT INTO trophy_meta VALUES (1, 0), (2, 0), (3, 0), (4, 0), (5, 0), (6, 1), (7, 0), (8, 0), (9, 0), (10, 0);
            INSERT INTO trophy_earned VALUES
                (1, 7, '2024-01-10 12:00:00', 1), (2, 7, '2024-01-20 12:00:00', 1),
                (3, 7, '2024-01-10 13:00:00', 1), (4, 7, NULL, 0), (4, 8, '2020-01-01 00:00:00', 1),
                (5, 7, NULL, 0),
                (6, 7, '2024-05-01 10:00:00', 1),
                (8, 7, NULL, 1),
                (10, 7, '2024-01-01 00:00:00', 1);
            SQL
        );

        $timeline = (new PlayerTimelineService($this->pdo))->getTimelineData(new Player(7, 'Player'), PlayerTimelineView::Groups);

        $this->assertSame(
            [
                ['Game', 'Game', null, 100, '2024-01-10', '2024-01-20'],
                ['First add-on', 'Game: First add-on', '001', 33, '2024-01-10', '2024-01-10'],
                ['No timestamps', 'No timestamps', null, 49, '2024-02-02', '2024-02-02'],
                ['Only an unobtainable trophy', 'Game: Only an unobtainable trophy', '003', 0, '2024-05-01', '2024-05-01'],
            ],
            array_map(
                static fn (PlayerTimelineEntry $entry): array => [
                    $entry->getLabel(),
                    $entry->getFullName(),
                    $entry->getGroupId(),
                    $entry->getProgress(),
                    $entry->getFirstTrophyDate()->format('Y-m-d'),
                    $entry->getLastTrophyDate()->format('Y-m-d'),
                ],
                $timeline?->getEntries() ?? []
            )
        );
        $this->assertSame('2024-01-01', $timeline?->getStartDate()->format('Y-m-d'));
        $this->assertSame('2024-06-01', $timeline?->getEndDate()->format('Y-m-d'));
    }

    public function testThereIsNoTimelineWithoutTrophiesOrWhenTheyAreNotShown(): void
    {
        $this->insertTitle(1, 'NPWR00001_00', 'Game', 0);
        $this->insertTitlePlayer('NPWR00001_00', 7, 1, '2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-03-02 08:00:00');
        $service = new PlayerTimelineService($this->pdo);

        foreach (PlayerTimelineView::cases() as $view) {
            $this->assertSame(null, $service->getTimelineData(new Player(9, 'Player'), $view));
            $this->assertSame(null, $service->getTimelineData(new Player(7, 'Player', PlayerStatus::FLAGGED), $view));
            $this->assertSame(null, $service->getTimelineData(new Player(7, 'Player', PlayerStatus::PRIVATE_PROFILE), $view));
        }
    }

    private function insertTitle(int $id, string $npCommunicationId, string $name, int $status): void
    {
        $statement = $this->pdo->prepare('INSERT INTO trophy_title (id, np_communication_id, name) VALUES (?, ?, ?)');
        $statement->execute([$id, $npCommunicationId, $name]);
        $statement = $this->pdo->prepare('INSERT INTO trophy_title_meta (np_communication_id, status) VALUES (?, ?)');
        $statement->execute([$npCommunicationId, $status]);
    }

    private function insertTitlePlayer(
        string $npCommunicationId,
        int $accountId,
        int $bronze,
        string $lastUpdatedDate,
        ?string $firstTrophyDate,
        ?string $lastTrophyDate,
        int $progress = 0,
    ): void {
        $statement = $this->pdo->prepare('INSERT INTO trophy_title_player
            (np_communication_id, account_id, bronze, progress, last_updated_date, first_trophy_date, last_trophy_date)
            VALUES (?, ?, ?, ?, ?, ?, ?)');
        $statement->execute([$npCommunicationId, $accountId, $bronze, $progress, $lastUpdatedDate, $firstTrophyDate, $lastTrophyDate]);
    }
}
