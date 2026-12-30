<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanQueue;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanQueueTest extends MysqlTestCase
{
    private const string ACCOUNT_ID = '18446744073709551615';

    private PlayerScanQueue $queue;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $fixture = new MysqlTrophyFixture($this->database);
        $fixture->addPlayer(self::ACCOUNT_ID);
        $fixture->addPlayer('8');
        $this->database->exec("INSERT INTO player_queue (online_id, ip_address) VALUES ('Hunter', ''), ('Trader', '')");
        $this->queue = new PlayerScanQueue($this->database);
    }

    public function testRemovesOnlyThePlayer(): void
    {
        $this->queue->remove('hunter');

        $this->assertSame(['Trader'], $this->names());
    }

    public function testANewNameTakesThePlaceOfTheOldOne(): void
    {
        $this->queue->rename('Hunter', 'Collector');
        $this->assertSame(['Collector', 'Trader'], $this->names());

        // Queued under both names.
        $this->queue->rename('Collector', 'Trader');
        $this->assertSame(['Trader'], $this->names());

        $this->queue->rename('Nobody', 'Somebody');
        $this->assertSame(['Trader'], $this->names());
    }

    public function testAFinishedPlayerHasTheirNextTurnFromNow(): void
    {
        $this->database->exec("UPDATE player SET last_updated_date = '2026-01-01 00:00:00'");

        $this->queue->finish('Hunter', self::ACCOUNT_ID);

        $this->assertSame(['Trader'], $this->names());
        $this->assertSame(
            [[self::ACCOUNT_ID]],
            $this->database
                ->query('SELECT account_id FROM player WHERE last_updated_date > NOW() - INTERVAL 1 MINUTE')
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testAPostponedPlayerHasTheirTurnAnHourLaterThanTheyWouldHave(): void
    {
        $this->database->exec("UPDATE player SET last_updated_date = '2026-01-01 00:00:00'");

        $this->queue->postpone('Hunter', self::ACCOUNT_ID);

        $this->assertSame(['Trader'], $this->names());
        $this->assertSame(
            ['2026-01-01 00:00:00', '2026-01-01 01:00:00'],
            $this->database
                ->query('SELECT last_updated_date FROM player ORDER BY account_id')
                ->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function testAPostponedPlayerWhoHasNeverBeenScannedGetsADate(): void
    {
        $this->database->exec('UPDATE player SET last_updated_date = NULL');

        $this->queue->postpone('Hunter', self::ACCOUNT_ID);

        $this->assertSame(
            1,
            $this->database
                ->query('SELECT COUNT(*) FROM player WHERE last_updated_date > NOW() - INTERVAL 1 MINUTE')
                ->fetchColumn()
        );
    }

    public function testAPlayerWhoIsNotHereYetIsOnlyRemoved(): void
    {
        $this->queue->finish('Hunter', null);
        $this->queue->postpone('Trader', null);

        $this->assertSame([], $this->names());
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return $this->database
            ->query('SELECT online_id FROM player_queue ORDER BY online_id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
