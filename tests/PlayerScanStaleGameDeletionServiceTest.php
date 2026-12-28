<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanStaleGameDeletionService;

final class PlayerScanStaleGameDeletionServiceTest extends TestCase
{
    private PlayerScanStaleGameDeletionService $service;

    protected function setUp(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('CREATE TABLE trophy_title_player (account_id TEXT NOT NULL, np_communication_id TEXT NOT NULL)');
        $database->exec("INSERT INTO trophy_title_player VALUES
            ('1', 'NPWR1'), ('1', 'NPWR2'), ('1', 'MERGE_1'), ('2', 'NPWR3')");

        $this->service = new PlayerScanStaleGameDeletionService($database);
    }

    public function testFindsOnlyThisPlayersPsnGamesThatWereNotListed(): void
    {
        $this->assertSame(['NPWR2'], $this->service->findMissingGames('1', ['NPWR1', 'NPWR9']));
        $this->assertSame([], $this->service->findMissingGames('1', ['NPWR1', 'NPWR2']));
    }

    public function testNoGamesAreMissingWhenSonyReturnsNoGames(): void
    {
        $this->assertSame([], $this->service->findMissingGames('1', []));
    }

    public function testSuppressesDeletionWhenScanDidNotCompleteCleanlyAndDeltaIsLarge(): void
    {
        $this->assertTrue($this->service->shouldSuppressDeletionForIncompleteScan(-50, false));
        $this->assertFalse($this->service->shouldSuppressDeletionForIncompleteScan(-49, false));
    }

    public function testDoesNotSuppressDeletionWhenScanCompletedCleanly(): void
    {
        $this->assertFalse($this->service->shouldSuppressDeletionForIncompleteScan(-50, true));
    }

    public function testRetriesWhenSonyReturnsNoGamesButLocalGamesExist(): void
    {
        $this->assertTrue($this->service->shouldRetryWhenSonyReturnsNoGames(0, 5));
        $this->assertFalse($this->service->shouldRetryWhenSonyReturnsNoGames(3, 5));
        $this->assertFalse($this->service->shouldRetryWhenSonyReturnsNoGames(0, 0));
    }
}
