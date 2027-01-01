<?php

declare(strict_types=1);

use PSN100\Queue\PlayerQueue;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerQueueTest extends MysqlTestCase
{
    private const string IP_ADDRESS = '192.0.2.1';

    private PlayerQueue $queue;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->queue = new PlayerQueue($this->database);
    }

    public function testThePlayerWhoHasWaitedTheLongestIsNext(): void
    {
        $this->database->exec(
            "INSERT INTO player_queue (online_id, ip_address, request_time) VALUES
            ('Newest', '', '2026-12-31 12:00:02'),
            ('Later', '', '2026-12-31 12:00:01'),
            ('Earlier', '', '2026-12-31 12:00:01'),
            ('Oldest', '', '2026-12-31 12:00:00')"
        );

        // In any case, because it is the same name to Sony.
        $this->assertSame(
            [1, 2, 3, 4, null],
            array_map($this->queue->findPosition(...), ['Oldest', 'earlier', 'LATER', 'Newest', 'Nobody'])
        );
    }

    public function testAPlayerInTheQueueKeepsThePlaceThere(): void
    {
        $this->database->exec(
            "INSERT INTO player_queue (online_id, ip_address, request_time)
            VALUES ('Hunter', '192.0.2.2', '2026-12-31 12:00:00')"
        );

        $this->assertTrue($this->queue->add('hunter', self::IP_ADDRESS));

        $this->assertSame(
            [['Hunter', '192.0.2.2', '2026-12-31 12:00:00']],
            $this->database
                ->query('SELECT online_id, ip_address, request_time FROM player_queue')
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testAnAddressCanOnlyHaveSoManyPlayersInTheQueue(): void
    {
        $this->addPlayers(PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS);

        $this->assertFalse($this->queue->add('Another', self::IP_ADDRESS));
        $this->assertSame(null, $this->queue->findPosition('Another'));

        // Somebody who is there already does not need a place.
        $this->assertTrue($this->queue->add('Player1', self::IP_ADDRESS));
        $this->assertTrue($this->queue->add('Another', '192.0.2.2'));

        $this->database->exec("DELETE FROM player_queue WHERE online_id = 'Player1'");
        $this->assertTrue($this->queue->add('Player1', self::IP_ADDRESS));
    }

    public function testTheSiteItselfCanAddAnyNumberOfPlayers(): void
    {
        for ($number = 1; $number <= PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS + 1; $number++) {
            $this->queue->addForTheSite("Player{$number}");
        }

        $this->queue->addForTheSite('player1');

        $this->assertSame(
            [[PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS + 1, '127.0.0.1']],
            $this->database
                ->query('SELECT COUNT(*), ip_address FROM player_queue GROUP BY ip_address')
                ->fetchAll(PDO::FETCH_NUM)
        );
    }

    public function testTwoRequestsCannotBothTakeTheLastPlaceOfAnAddress(): void
    {
        $this->addPlayers(PlayerQueue::MAX_PLAYERS_PER_IP_ADDRESS - 1);
        $first = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $second = MysqlTestDatabase::openSecondConnection();
        $second->exec('SET max_execution_time = 50');
        $hasWaited = false;

        $first->interruptBefore('INSERT INTO player_queue', function () use ($second, &$hasWaited): void {
            // Only requests from the same address wait for each other.
            $this->assertTrue(new PlayerQueue($second)->add('Another', '192.0.2.2'));

            try {
                (void) new PlayerQueue($second)->add('Late', self::IP_ADDRESS);
            } catch (PDOException) {
                $hasWaited = true;
            }
        });

        $this->assertTrue(new PlayerQueue($first)->add('Last', self::IP_ADDRESS));
        $this->assertTrue($hasWaited);
        $this->assertFalse(new PlayerQueue($second)->add('Late', self::IP_ADDRESS));
    }

    public function testTellsWhatTheWorkerWithThePlayerIsDoing(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO setting (id, refresh_token, npsso, scanning, scan_progress) VALUES
                (1, '', '', '1', NULL),
                (2, '', '', 'Hunter', '{"title": "Reading the profile."}'),
                (3, '', '', 'Trader', NULL)
            SQL
        );

        $this->assertSame('Reading the profile.', $this->queue->findScanProgress('hunter')?->text);
        $this->assertSame('', $this->queue->findScanProgress('Trader')?->text);
        $this->assertSame(null, $this->queue->findScanProgress('Nobody'));
    }

    private function addPlayers(int $count): void
    {
        for ($number = 1; $number <= $count; $number++) {
            $this->assertTrue($this->queue->add("Player{$number}", self::IP_ADDRESS));
        }
    }
}
