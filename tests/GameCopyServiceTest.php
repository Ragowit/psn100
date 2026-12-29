<?php

declare(strict_types=1);

use PSN100\Admin\GameCopyService;
use PSN100\TrophyCalculator;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class GameCopyServiceTest extends TestCase
{
    private const string CHILD = 'NPWR00001_00';
    private const string PARENT = 'MERGE_000001';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();
        $this->fixture = $database === null ? null : new MysqlTrophyFixture($database);

        foreach ([self::CHILD, self::PARENT] as $title) {
            $this->fixture?->addTitle($title, ['default' => ['bronze', 'gold', 'platinum']]);
        }
    }

    public function testCopyingNewTrophiesRecalculatesTheMergedTitleAndItsPlayers(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addMerge(self::CHILD, self::PARENT);
        $this->fixture->addTrophy(self::CHILD, 'default', 3, 'silver');
        $this->fixture->execute(
            'INSERT INTO trophy_title_player (
                np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date
            ) VALUES (?, 7, 1, 0, 1, 1, 100, ?), (?, 8, 1, 0, 0, 0, 14, ?)',
            [self::PARENT, '2024-01-01 00:00:00', self::PARENT, '2024-02-02 00:00:00']
        );

        (new GameCopyService($this->fixture->database))->copyChildToParent(
            $this->gameId(self::CHILD),
            $this->gameId(self::PARENT)
        );

        $this->assertSame('silver 3', $this->fixture->fetchValue(
            'SELECT name FROM trophy WHERE np_communication_id = ? AND order_id = 3',
            [self::PARENT]
        ));

        foreach (['trophy_group', 'trophy_title'] as $table) {
            $this->assertSame('1,1,1,1', $this->fixture->fetchValue(
                "SELECT CONCAT_WS(',', bronze, silver, gold, platinum) FROM {$table} WHERE np_communication_id = ?",
                [self::PARENT]
            ), "The totals in {$table}.");
        }

        $this->assertSame(
            [1, 0, 1, 1, 77, '2024-01-01 00:00:00', null, null],
            $this->fixture->fetchTitlePlayer(self::PARENT, '7')
        );
        $this->assertSame(
            [1, 0, 0, 0, 11, '2024-02-02 00:00:00', null, null],
            $this->fixture->fetchTitlePlayer(self::PARENT, '8')
        );
    }

    public function testCopyingAnotherTypeAndStatusRecalculatesThePlayersWithThoseTrophies(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addMerge(self::CHILD, self::PARENT);
        $this->fixture->earn(self::PARENT, '7', [0 => '2024-01-01 00:00:00', 1 => '2024-01-02 00:00:00']);
        $this->fixture->earn(self::PARENT, '8', [2 => '2024-02-02 00:00:00']);
        $calculator = new TrophyCalculator($this->fixture->database);
        $calculator->recalculateScannedTitle(self::PARENT, '7', '2024-01-02T00:00:00Z');
        $calculator->recalculateScannedTitle(self::PARENT, '8', '2024-02-02T00:00:00Z');
        $this->fixture->execute(
            "UPDATE trophy SET type = 'silver' WHERE id = ?",
            [$this->fixture->trophyId(self::CHILD, 0)]
        );
        $this->fixture->setUnobtainable(self::CHILD, 1);

        (new GameCopyService($this->fixture->database))->copyChildToParent(
            $this->gameId(self::CHILD),
            $this->gameId(self::PARENT)
        );

        $this->assertSame('0,1,0,1', $this->fixture->fetchValue(
            "SELECT CONCAT_WS(',', bronze, silver, gold, platinum) FROM trophy_title WHERE np_communication_id = ?",
            [self::PARENT]
        ));
        // 99 because the platinum is still missing.
        $this->assertSame(
            [0, 1, 0, 0, 99, '2024-01-02 00:00:00', '2024-01-01 00:00:00', '2024-01-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PARENT, '7')
        );
        $this->assertSame(
            [0, 0, 0, 1, 0, '2024-02-02 00:00:00', '2024-02-02 00:00:00', '2024-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PARENT, '8')
        );
    }

    private function gameId(string $npCommunicationId): int
    {
        return (int) $this->fixture?->fetchValue(
            'SELECT id FROM trophy_title WHERE np_communication_id = ?',
            [$npCommunicationId]
        );
    }
}
