<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\Player;
use PSN100\PlayerStatus;
use PSN100\PlayerSummary;
use PSN100\PlayerSummaryService;

require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerSummaryServiceTest extends MysqlTestCase
{
    private PlayerSummaryService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        // The third game is delisted, so it doesn't count. The player has more trophies in the fourth one than it has.
        $this->addGame('NPWR00001_00', [10, 5, 3, 1], [8, 4, 2, 1], 75);
        $this->addGame('NPWR00002_00', [5, 2, 1, 0], [1, 1, 0, 0], 20);
        $this->addGame('NPWR00003_00', [9, 9, 9, 0], [1, 1, 1, 0], 100, GameAvailabilityStatus::DELISTED);
        $this->addGame('NPWR00004_00', [1, 0, 0, 0], [5, 0, 0, 0], 100);
        $this->fixture->addProgress('NPWR00001_00', '7', ['progress' => 50]);
        $this->service = new PlayerSummaryService($this->database);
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

    /**
     * @param list<int> $trophies bronze, silver, gold and platinum trophies of the game
     * @param list<int> $earned those that the player has
     */
    private function addGame(
        string $npCommunicationId,
        array $trophies,
        array $earned,
        int $progress,
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
    ): void {
        $types = ['bronze', 'silver', 'gold', 'platinum'];
        $this->fixture->addGame($npCommunicationId, array_combine($types, $trophies), ['status' => $status->value]);
        $this->fixture->addProgress(
            $npCommunicationId,
            '42',
            [...array_combine($types, $earned), 'progress' => $progress]
        );
    }
}
