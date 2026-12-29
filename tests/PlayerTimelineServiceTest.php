<?php

declare(strict_types=1);

use PSN100\PlayerTimelineService;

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

        $timeline = (new PlayerTimelineService($this->pdo))->getTimelineData(7);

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
    ): void {
        $statement = $this->pdo->prepare('INSERT INTO trophy_title_player
            (np_communication_id, account_id, bronze, progress, last_updated_date, first_trophy_date, last_trophy_date)
            VALUES (?, ?, ?, 0, ?, ?, ?)');
        $statement->execute([$npCommunicationId, $accountId, $bronze, $lastUpdatedDate, $firstTrophyDate, $lastTrophyDate]);
    }
}
