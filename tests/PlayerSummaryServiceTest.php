<?php

declare(strict_types=1);

use PSN100\Player;
use PSN100\PlayerStatus;
use PSN100\PlayerSummary;
use PSN100\PlayerSummaryService;

require_once __DIR__ . '/TestCase.php';

final class PlayerSummaryServiceTest extends TestCase
{
    private PlayerSummaryService $service;

    #[\Override]
    protected function setUp(): void
    {
        // The third game is delisted, so it doesn't count. The player has more trophies in the fourth one than it has.
        $database = new PDO('sqlite::memory:');
        $database->exec(
            "CREATE TABLE trophy_title (np_communication_id TEXT, bronze INTEGER, silver INTEGER, gold INTEGER,
                platinum INTEGER);
            CREATE TABLE trophy_title_meta (np_communication_id TEXT, status INTEGER);
            CREATE TABLE trophy_title_player (np_communication_id TEXT, account_id INTEGER, progress INTEGER,
                bronze INTEGER, silver INTEGER, gold INTEGER, platinum INTEGER);
            INSERT INTO trophy_title VALUES ('NPWR001', 10, 5, 3, 1), ('NPWR002', 5, 2, 1, 0), ('NPWR003', 9, 9, 9, 0),
                ('NPWR004', 1, 0, 0, 0);
            INSERT INTO trophy_title_meta VALUES ('NPWR001', 0), ('NPWR002', 0), ('NPWR003', 1), ('NPWR004', 0);
            INSERT INTO trophy_title_player VALUES ('NPWR001', 42, 75, 8, 4, 2, 1), ('NPWR002', 42, 20, 1, 1, 0, 0),
                ('NPWR003', 42, 100, 1, 1, 1, 0), ('NPWR004', 42, 100, 5, 0, 0, 0), ('NPWR001', 7, 50, 0, 0, 0, 0)"
        );
        $this->service = new PlayerSummaryService($database);
    }

    public function testSumsUpTheGamesThatCount(): void
    {
        $this->assertSummary(new PlayerSummary(3, 1, 65.0, 10), new Player(42, 'Player'));
    }

    public function testAPlayerWithoutGamesHasNothing(): void
    {
        $this->assertSummary(new PlayerSummary(), new Player(99, 'Player'));
    }

    public function testThePlayersWhoseNumbersAreNotShownHaveNoSummary(): void
    {
        foreach (PlayerStatus::cases() as $status) {
            $summary = $this->service->getSummary(new Player(42, 'Player', $status));

            $this->assertSame($status->isRestricted(), $summary === null);
        }
    }

    private function assertSummary(PlayerSummary $expected, Player $player): void
    {
        $this->assertSame((array) $expected, (array) $this->service->getSummary($player));
    }
}
