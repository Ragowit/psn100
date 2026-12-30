<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanCompletionService;
use PSN100\GameAvailabilityStatus;
use PSN100\PlayerStatus;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanCompletionServiceTest extends TestCase
{
    private const string PLAYER = '18446744073709551615';
    private const string OTHER_PLAYER = '9223372036854775807';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();
        $this->fixture = $database === null ? null : new MysqlTrophyFixture($database);
        $this->fixture?->addPlayer(self::PLAYER);
        $this->fixture?->addPlayer(self::OTHER_PLAYER);
    }

    public function testCompletedScanSavesLevelAndStatus(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->addTitlePlayer('NPWR00001_00', [10, 5, 2, 1]);
        $this->addTitlePlayer('NPWR00002_00', [3, 0, 0, 0]);
        $this->addTitlePlayer('NPWR00003_00', [100, 100, 100, 100], status: GameAvailabilityStatus::MERGED);
        $this->addTitlePlayer('NPWR00004_00', [7, 7, 7, 7], accountId: self::OTHER_PLAYER);
        $this->setPlayer(['status' => PlayerStatus::NEW_PLAYER->value]);

        $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 21, '');

        // 13 * 15 + 5 * 30 + 2 * 90 + 300 = 825 points, and 60 points per level at the start.
        $this->assertSame(
            ['bronze' => 13, 'silver' => 5, 'gold' => 2, 'platinum' => 1, 'points' => 825, 'level' => 14, 'progress' => 75],
            $this->fetchPlayer(['bronze', 'silver', 'gold', 'platinum', 'points', 'level', 'progress'])
        );
        $this->assertSame(['status' => PlayerStatus::NORMAL->value], $this->fetchPlayer(['status']));
    }

    public function testPlayersWithoutUpdatedGamesWithinAYearBecomeInactive(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 0, '');
        $this->assertSame(['status' => PlayerStatus::INACTIVE->value], $this->fetchPlayer(['status']), 'No games.');

        $this->addTitlePlayer('NPWR00001_00', [1, 0, 0, 0], updatedDaysAgo: 370);
        $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 1, '');
        $this->assertSame(['status' => PlayerStatus::INACTIVE->value], $this->fetchPlayer(['status']));

        // Any game counts, also one that gives no trophies.
        $this->addTitlePlayer('NPWR00002_00', [0, 0, 0, 0], updatedDaysAgo: 360, status: GameAvailabilityStatus::MERGED);
        $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 1, '');
        $this->assertSame(['status' => PlayerStatus::NORMAL->value], $this->fetchPlayer(['status']));
    }

    public function testFlaggedPlayersStayFlagged(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->addTitlePlayer('NPWR00001_00', [4, 0, 0, 0]);
        $this->setPlayer(['status' => PlayerStatus::FLAGGED->value]);

        $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 4, '');

        $this->assertSame(
            ['bronze' => 4, 'status' => PlayerStatus::FLAGGED->value],
            $this->fetchPlayer(['bronze', 'status'])
        );
    }

    public function testDifferentTrophyCountsAreScannedAgainOnce(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle('NPWR00001_00', ['default' => ['bronze', 'silver', 'gold']]);
        $this->fixture->addTitle('MERGE_000001', ['default' => ['bronze', 'silver', 'gold']]);
        $this->fixture->earn('NPWR00001_00', self::PLAYER, [0 => null, 1 => null]);
        $this->fixture->earn('NPWR00001_00', self::OTHER_PLAYER, [0 => null, 1 => null, 2 => null]);
        $this->fixture->earn('MERGE_000001', self::PLAYER, [0 => null, 1 => null]);
        $this->fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, progress, earned) VALUES (?, ?, 5, 0)',
            [$this->fixture->trophyId('NPWR00001_00', 2), self::PLAYER]
        );
        $this->setPlayer(['trophy_count_npwr' => 10, 'trophy_count_sony' => 11]);

        foreach ([1, 3] as $sonyTotal) {
            $result = $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, $sonyTotal, 'recheck');
            $this->assertTrue($result->shouldContinueScan(), "Sony has {$sonyTotal} trophies.");
            $this->assertSame([10, 11], $this->fetchTrophyCounts(), 'Saved when the scan is done.');
        }

        $result = $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 3, '');
        $this->assertFalse($result->shouldContinueScan(), 'Only scanned again when the caller asks for it.');
        $this->assertSame([2, 3], $this->fetchTrophyCounts());

        $result = $this->service()->recalculatePlayerTrophyStatsAndStatus(self::PLAYER, 2, 'recheck');
        $this->assertFalse($result->shouldContinueScan(), 'The same number as Sony has.');
        $this->assertSame([2, 2], $this->fetchTrophyCounts());
    }

    public function testRarityTotalsAreCountedFromTheEarnedTrophies(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle('NPWR00001_00', ['default' => ['bronze', 'bronze', 'silver', 'gold']]);
        $this->fixture->addTitle('NPWR00002_00', ['default' => ['bronze', 'gold', 'platinum']]);
        $this->setRarity('NPWR00001_00', [[1, 'COMMON', 2, 'UNCOMMON'], [20, 'RARE', 5, 'RARE'], [0, 'NONE', 0, 'NONE'], [9, 'COMMON', 9, 'EPIC']]);
        $this->setRarity('NPWR00002_00', [[300, 'EPIC', 70, 'EPIC'], [10000, 'LEGENDARY', 800, 'LEGENDARY'], [40, 'UNCOMMON', 3, 'COMMON']]);
        $this->fixture->earn('NPWR00001_00', self::PLAYER, [0 => null, 1 => null, 2 => null]);
        $this->fixture->earn('NPWR00002_00', self::PLAYER, [0 => null, 1 => null]);
        $this->fixture->earn('NPWR00002_00', self::OTHER_PLAYER, [2 => null]);
        $this->fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, progress, earned) VALUES (?, ?, 5, 0)',
            [$this->fixture->trophyId('NPWR00001_00', 3), self::PLAYER]
        );

        $this->service()->updateRarityPointsForActivePlayer(self::PLAYER);

        $expected = [
            'rarity_points' => 10321, 'common' => 1, 'uncommon' => 0, 'rare' => 1, 'epic' => 1, 'legendary' => 1,
            'in_game_rarity_points' => 877, 'in_game_common' => 0, 'in_game_uncommon' => 1, 'in_game_rare' => 1,
            'in_game_epic' => 1, 'in_game_legendary' => 1,
        ];
        $this->assertSame($expected, $this->fetchPlayer(array_keys($expected)));

        $this->setPlayer(['status' => PlayerStatus::FLAGGED->value, 'rarity_points' => 7]);
        $this->service()->updateRarityPointsForActivePlayer(self::PLAYER);
        $this->assertSame(['rarity_points' => 7], $this->fetchPlayer(['rarity_points']), 'Only for active players.');
    }

    public function testRarityTotalsAreZeroWithoutTrophies(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->setPlayer(['rarity_points' => 7, 'common' => 7]);

        $this->service()->updateRarityPointsForActivePlayer(self::PLAYER);

        $this->assertSame(['rarity_points' => 0, 'common' => 0], $this->fetchPlayer(['rarity_points', 'common']));
    }

    public function testFinalizeSuccessfulScanRemovesOnlyTheScannedPlayerFromTheQueue(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->execute(
            "INSERT INTO player_queue (online_id, ip_address) VALUES ('CurrentPsnName', ''), ('SomeoneElse', '')"
        );
        $this->setPlayer(['last_updated_date' => null]);

        $this->service()->finalizeSuccessfulScan(self::PLAYER, 'CurrentPsnName');

        $this->assertSame(
            ['SomeoneElse'],
            $this->fixture->execute('SELECT online_id FROM player_queue')->fetchAll(PDO::FETCH_COLUMN)
        );
        $this->assertSame(1, $this->fixture->fetchValue(
            'SELECT last_updated_date BETWEEN NOW() - INTERVAL 1 MINUTE AND NOW() FROM player WHERE account_id = ?',
            [self::PLAYER]
        ));
    }

    /**
     * @return list<int|string|null> our number of trophies, and Sony's
     */
    private function fetchTrophyCounts(): array
    {
        return array_values($this->fetchPlayer(['trophy_count_npwr', 'trophy_count_sony']));
    }

    private function service(): PlayerScanCompletionService
    {
        return new PlayerScanCompletionService($this->fixture->database);
    }

    /**
     * @param array{0: int, 1: int, 2: int, 3: int} $trophies bronze, silver, gold and platinum
     */
    private function addTitlePlayer(
        string $npCommunicationId,
        array $trophies,
        int $updatedDaysAgo = 1,
        GameAvailabilityStatus $status = GameAvailabilityStatus::NORMAL,
        string $accountId = self::PLAYER,
    ): void {
        $this->fixture->addTitle($npCommunicationId, []);
        $this->fixture->execute(
            'UPDATE trophy_title_meta SET status = ? WHERE np_communication_id = ?',
            [$status->value, $npCommunicationId]
        );
        $this->fixture->execute(
            'INSERT INTO trophy_title_player (
                np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date
            ) VALUES (?, ?, ?, ?, ?, ?, 0, NOW() - INTERVAL ? DAY)',
            [$npCommunicationId, $accountId, ...$trophies, $updatedDaysAgo]
        );
    }

    /**
     * @param list<array{0: int, 1: string, 2: int, 3: string}> $rarities points and name, and the same in the game
     */
    private function setRarity(string $npCommunicationId, array $rarities): void
    {
        foreach ($rarities as $orderId => $rarity) {
            $this->fixture->execute(
                'UPDATE trophy_meta
                SET rarity_point = ?, rarity_name = ?, in_game_rarity_point = ?, in_game_rarity_name = ?
                WHERE trophy_id = ?',
                [...$rarity, $this->fixture->trophyId($npCommunicationId, $orderId)]
            );
        }
    }

    /**
     * @param array<string, int|string|null> $values by column
     */
    private function setPlayer(array $values): void
    {
        $this->fixture->execute(
            'UPDATE player SET ' . implode(' = ?, ', array_keys($values)) . ' = ? WHERE account_id = ?',
            [...array_values($values), self::PLAYER]
        );
    }

    /**
     * @param list<string> $columns
     * @return array<string, int|string|null>
     */
    private function fetchPlayer(array $columns): array
    {
        return $this->fixture->execute(
            'SELECT ' . implode(', ', $columns) . ' FROM player WHERE account_id = ?',
            [self::PLAYER]
        )->fetch(PDO::FETCH_ASSOC);
    }
}
