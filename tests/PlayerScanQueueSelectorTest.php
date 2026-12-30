<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanQueueSelector;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanQueueSelectorTest extends MysqlTestCase
{
    private MysqlTrophyFixture $fixture;

    private int $lastAccountId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->lastAccountId = 0;
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning) VALUES (1, '', '', '1'), (2, '', '', '2')"
        );
        $this->setTime('2024-06-15 12:00:00');
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->database->exec('SET timestamp = DEFAULT');
    }

    public function testNobodyIsSelectedWhenEverybodyHasBeenScanned(): void
    {
        $this->assertSame(null, $this->select());

        $this->addPlayer('just-scanned', '2024-06-15 11:59:00');

        $this->assertSame(null, $this->select());
    }

    public function testTheQueueGoesFirstAndItsOldestRequestBeforeTheOthers(): void
    {
        $this->addPlayer('top-player', '2024-01-01 00:00:00', rankings: [1, 1, 1]);
        $this->addPlayer('newer', '2024-06-15 11:59:00');
        $this->addPlayer('older', '2024-06-15 11:59:00');
        $this->enqueue('newer', '2024-06-15 11:30:00');
        $this->enqueue('older', '2024-06-15 11:00:00');

        $player = new PlayerScanQueueSelector($this->database)->selectNextCandidate(1);

        $this->assertSame(['older', '3'], [$player?->onlineId, $player?->accountId]);
    }

    public function testAQueuedNameThatNobodyHereHasIsSelectedWithoutAnAccount(): void
    {
        $this->enqueue('brand-new', '2024-06-15 11:00:00');

        $player = new PlayerScanQueueSelector($this->database)->selectNextCandidate(1);

        $this->assertSame(['brand-new', null], [$player?->onlineId, $player?->accountId]);
    }

    public function testPlayersWithAnotherWorkerAreLeftOut(): void
    {
        $this->database->exec("UPDATE setting SET scanning = 'busy' WHERE id = 2");
        $this->enqueue('busy', '2024-06-15 11:00:00');
        $this->enqueue('available', '2024-06-15 11:30:00');
        $this->assertSame('available', $this->select());

        $this->database->exec('DELETE FROM player_queue');
        $this->addPlayer('busy', '2024-01-01 00:00:00');
        $this->addPlayer('second', '2024-02-01 00:00:00');
        $this->addPlayer('third', '2024-03-01 00:00:00');
        $this->assertSame('second', $this->select());

        // The worker's own player is one whose scan starts over.
        $this->assertSame('busy', $this->select(workerId: 2));
    }

    public function testTheBetterThePlayerTheMoreOftenTheyAreScanned(): void
    {
        // One of the three rankings is enough.
        $intervals = [
            [[100, 20000, 20000], '1 HOUR'],
            [[20000, 100, 20000], '1 HOUR'],
            [[20000, 20000, 100], '1 HOUR'],
            [[101, 20000, 20000], '1 DAY'],
            [[20000, 1000, 20000], '1 DAY'],
            [[20000, 20000, 1000], '1 DAY'],
            // Around rank 10,000, which decides whose trophies count for the rarity.
            [[9750, 20000, 20000], '1 DAY'],
            [[20000, 10250, 20000], '1 DAY'],
            [[20000, 20000, 10000], '1 DAY'],
            [[1001, 20000, 20000], '1 WEEK'],
            [[20000, 9749, 20000], '1 WEEK'],
            [[20000, 20000, 5000], '1 WEEK'],
        ];
        // Their turn has come too, but the others go first.
        $this->addPlayer('waiting', '2024-06-01 12:00:00', rankings: [20000, 20000, 20000]);

        foreach ($intervals as [$rankings, $interval]) {
            $description = implode(', ', $rankings);
            $this->addPlayer('ranked', '2024-06-15 12:00:00', rankings: $rankings);

            $this->setLastScan('ranked', $interval, secondsLater: 1);
            $this->assertSame('waiting', $this->select(), $description);

            $this->setLastScan('ranked', $interval, secondsLater: -1);
            $this->assertSame('ranked', $this->select(), $description);

            $this->database->exec(
                "DELETE p, pr FROM player p JOIN player_ranking pr USING (account_id) WHERE p.online_id = 'ranked'"
            );
        }
    }

    public function testHowOftenTheOthersAreScannedDependsOnTheStatus(): void
    {
        $intervals = [
            [PlayerStatus::UNAVAILABLE, '1 DAY'],
            [PlayerStatus::NORMAL, '1 WEEK'],
            [PlayerStatus::NEW_PLAYER, '1 WEEK'],
            [PlayerStatus::PRIVATE_PROFILE, '1 MONTH'],
            // Only to see whether they have opted out or become private.
            [PlayerStatus::FLAGGED, '1 MONTH'],
            [PlayerStatus::INACTIVE, '3 MONTH'],
        ];

        foreach ($intervals as [$status, $interval]) {
            $this->addPlayer('player', '2024-06-15 12:00:00', $status);

            $this->setLastScan('player', $interval, secondsLater: 1);
            $this->assertSame(null, $this->select(), $status->name);

            $this->setLastScan('player', $interval, secondsLater: -1);
            $this->assertSame('player', $this->select(), $status->name);

            $this->database->exec('DELETE FROM player');
        }
    }

    public function testMonthsEndOnTheLastDayOfAShorterMonth(): void
    {
        $this->setTime('2026-03-31 12:00:00');
        $this->addPlayer('private', '2026-02-28 12:00:00', PlayerStatus::PRIVATE_PROFILE);
        $this->assertSame(null, $this->select());

        $this->setLastScan('private', '1 MONTH', secondsLater: -1);
        $this->assertSame('private', $this->select());
    }

    public function testMoreImportantPlayersGoFirstHoweverLongTheOthersHaveWaited(): void
    {
        $this->addPlayer('ranked', '2024-06-15 11:59:00', rankings: [30000, 30000, 30000]);
        $this->addPlayer('inactive', '2020-01-01 00:00:00', PlayerStatus::INACTIVE);
        $this->addPlayer('private', '2021-01-01 00:00:00', PlayerStatus::PRIVATE_PROFILE);
        $this->addPlayer('normal', '2022-01-01 00:00:00');
        $this->addPlayer('unavailable', '2023-01-01 00:00:00', PlayerStatus::UNAVAILABLE);
        $this->addPlayer('top-10000', '2024-01-01 00:00:00', rankings: [5000, 5000, 5000]);
        $this->addPlayer('top-1000', '2024-02-01 00:00:00', rankings: [500, 500, 500]);
        $this->addPlayer('top-100', '2024-03-01 00:00:00', rankings: [50, 50, 50]);
        $this->enqueue('queued', '2024-06-15 11:59:00');

        $order = [
            'queued', 'top-100', 'top-1000', 'top-10000', 'unavailable', 'normal', 'private', 'inactive', 'ranked',
        ];

        foreach ($order as $onlineId) {
            $this->assertSame($onlineId, $this->select());

            $this->fixture->execute('DELETE FROM player_queue');
            $this->fixture->execute('UPDATE player SET last_updated_date = NOW() WHERE online_id = ?', [$onlineId]);
        }
    }

    public function testTheOneWhoHasWaitedTheLongestGoesFirstWhateverMadeThemImportant(): void
    {
        $this->addPlayer('points', '2024-06-15 10:30:00', rankings: [10, 5000, 5000]);
        $this->addPlayer('rarity', '2024-06-15 10:00:00', rankings: [5000, 10, 5000]);
        $this->addPlayer('in-game', '2024-06-15 09:00:00', rankings: [5000, 5000, 10]);
        $this->assertSame('in-game', $this->select());

        // The name decides between two who have waited equally long.
        $this->database->exec("UPDATE player SET last_updated_date = '2024-06-15 09:00:00'");
        $this->assertSame('in-game', $this->select());
        $this->database->exec("UPDATE player SET online_id = 'zeta' WHERE online_id = 'in-game'");
        $this->assertSame('points', $this->select());
    }

    public function testRankedPlayersAreScannedWhenNobodysTurnHasCome(): void
    {
        $this->addPlayer('top-player', '2024-06-15 11:30:00', rankings: [1, 1, 1]);
        $this->addPlayer('ranked', '2024-06-15 11:20:00', rankings: [30000, 30000, 30000]);
        // They were ranked when the list was made.
        $this->addPlayer('now-private', '2024-06-15 11:00:00', PlayerStatus::PRIVATE_PROFILE, [20, 20, 20]);

        $this->assertSame('ranked', $this->select());
    }

    private function select(int $workerId = 1): ?string
    {
        return new PlayerScanQueueSelector($this->database)->selectNextCandidate($workerId)?->onlineId;
    }

    private function setTime(string $time): void
    {
        $this->database->exec("SET timestamp = UNIX_TIMESTAMP('{$time}')");
    }

    /**
     * @param list<int> $rankings by points, by rarity and by rarity in the game
     */
    private function addPlayer(
        string $onlineId,
        string $lastScan,
        PlayerStatus $status = PlayerStatus::NORMAL,
        array $rankings = [],
    ): void {
        $accountId = (string) ++$this->lastAccountId;
        $this->fixture->addPlayer($accountId);
        $this->fixture->execute(
            'UPDATE player SET online_id = ?, last_updated_date = ?, status = ? WHERE account_id = ?',
            [$onlineId, $lastScan, $status->value, $accountId]
        );

        if ($rankings !== []) {
            $this->fixture->execute(
                'INSERT INTO player_ranking (
                    account_id, ranking, ranking_country, rarity_ranking, rarity_ranking_country,
                    in_game_rarity_ranking, in_game_rarity_ranking_country
                ) VALUES (?, ?, 1, ?, 1, ?, 1)',
                [$accountId, ...$rankings]
            );
        }
    }

    /**
     * Has the player scanned a while ago, or some seconds later than that.
     */
    private function setLastScan(string $onlineId, string $interval, int $secondsLater): void
    {
        $this->fixture->execute(
            "UPDATE player SET last_updated_date = NOW() - INTERVAL {$interval} + INTERVAL ? SECOND WHERE online_id = ?",
            [$secondsLater, $onlineId]
        );
    }

    private function enqueue(string $onlineId, string $requestTime): void
    {
        $this->fixture->execute(
            'INSERT INTO player_queue (online_id, request_time, ip_address) VALUES (?, ?, ?)',
            [$onlineId, $requestTime, '']
        );
    }
}
