<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanStaleGameDeletionService;

final class PlayerScanStaleGameDeletionServiceTest extends TestCase
{
    private PDO $database;

    private PlayerScanStaleGameDeletionService $service;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE trophy_title_player (account_id TEXT NOT NULL, np_communication_id TEXT NOT NULL)'
        );
        $this->database->exec("INSERT INTO trophy_title_player VALUES
            ('1', 'NPWR1'), ('1', 'NPWR2'), ('1', 'MERGE_1'), ('2', 'NPWR3')");

        $this->service = new PlayerScanStaleGameDeletionService($this->database);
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

    public function testDeletesTheGameWithItsTrophiesAndTheMergedGameOnlyWithTheLastOfItsGames(): void
    {
        $this->addTrophies();

        $this->service->deleteGames('1', ['NPWR2']);
        $this->assertSame(['1 MERGE_1', '1 NPWR1', '2 NPWR3'], $this->games());
        $this->assertSame(['1 MERGE_1', '1 NPWR1', '2 NPWR1'], $this->gamesWithTrophies());

        $this->service->deleteGames('1', ['NPWR1']);
        $this->assertSame(['2 NPWR3'], $this->games());
        $this->assertSame(['2 NPWR1'], $this->gamesWithTrophies());
    }

    public function testAnInterruptedDeletionIsFinishedByTheNextScan(): void
    {
        $this->addTrophies();
        $this->database->exec(
            "CREATE TRIGGER interruption BEFORE DELETE ON trophy_earned BEGIN SELECT RAISE(ABORT, 'interrupted'); END"
        );

        $exception = null;
        try {
            $this->service->deleteGames('1', ['NPWR2']);
        } catch (PDOException $exception) {
        }
        $this->database->exec('DROP TRIGGER interruption');

        $this->assertTrue($exception !== null);
        $this->assertSame(['NPWR2'], $this->service->findMissingGames('1', ['NPWR1']));

        $this->service->deleteGames('1', ['NPWR2']);
        $this->assertSame(['1 MERGE_1', '1 NPWR1', '2 NPWR1'], $this->gamesWithTrophies());
    }

    /**
     * NPWR1 and NPWR2 are merged into MERGE_1.
     */
    private function addTrophies(): void
    {
        $this->database->exec(
            'CREATE TABLE trophy_title_meta (np_communication_id TEXT NOT NULL, parent_np_communication_id TEXT)'
        );
        $this->database->exec("INSERT INTO trophy_title_meta VALUES
            ('NPWR1', 'MERGE_1'), ('NPWR2', 'MERGE_1'), ('NPWR3', NULL), ('MERGE_1', NULL)");
        $this->database->exec('CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL)');
        $this->database->exec("INSERT INTO trophy VALUES (1, 'NPWR1'), (2, 'NPWR2'), (3, 'MERGE_1')");
        $this->database->exec('CREATE TABLE trophy_earned (trophy_id INTEGER NOT NULL, account_id TEXT NOT NULL)');
        $this->database->exec("INSERT INTO trophy_earned VALUES (1, '1'), (2, '1'), (3, '1'), (1, '2')");
    }

    /**
     * @return list<string>
     */
    private function games(): array
    {
        return $this->database->query(
            "SELECT account_id || ' ' || np_communication_id FROM trophy_title_player ORDER BY 1"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return list<string>
     */
    private function gamesWithTrophies(): array
    {
        return $this->database->query(
            "SELECT DISTINCT te.account_id || ' ' || t.np_communication_id FROM trophy_earned te
            JOIN trophy t ON t.id = te.trophy_id ORDER BY 1"
        )->fetchAll(PDO::FETCH_COLUMN);
    }
}
