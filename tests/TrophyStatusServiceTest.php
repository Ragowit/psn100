<?php

declare(strict_types=1);

use PSN100\Admin\TrophyStatusService;
use PSN100\TrophyMetaStatus;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyStatusServiceTest extends TestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string OTHER_TITLE = 'NPWR00002_00';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();

        if ($database === null) {
            return;
        }

        $this->fixture = new MysqlTrophyFixture($database);
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'silver'], '001' => ['bronze', 'gold']]);
        $this->fixture->addTitle(self::OTHER_TITLE, ['default' => ['bronze', 'bronze']]);
    }

    public function testRejectsAnEmptyTrophyList(): void
    {
        try {
            new TrophyStatusService(new PDO('sqlite::memory:'))->updateTrophies([], TrophyMetaStatus::Unobtainable);
            $this->fail('Expected InvalidArgumentException for an empty trophy list.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('No trophies were provided.', $exception->getMessage());
        }
    }

    public function testChangesTheStatusTheTotalsAndTheChangelogOfEachTitle(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $silver = $this->fixture->trophyId(self::TITLE, 1);
        $gold = $this->fixture->trophyId(self::TITLE, 3);
        $bronze = $this->fixture->trophyId(self::OTHER_TITLE, 0);

        $result = new TrophyStatusService($this->fixture->database)
            ->updateTrophies([$silver, $silver, $gold, $bronze], TrophyMetaStatus::Unobtainable);

        $this->assertSame(
            ["{$silver} (silver 1)", "{$gold} (gold 3)", "{$bronze} (bronze 0)"],
            $result->getTrophyNames()
        );
        $this->assertSame('unobtainable', $result->getStatusText());
        $this->assertSame([$silver, $gold, $bronze], $this->fetchUnobtainable());
        $this->assertSame([[2, 0, 0], [1, 0, 0]], $this->fetchTitles());
        $this->assertSame(
            [['GAME_UNOBTAINABLE', self::TITLE], ['GAME_UNOBTAINABLE', self::OTHER_TITLE]],
            $this->fetchChanges()
        );

        $result = new TrophyStatusService($this->fixture->database)->updateTrophies([$gold], 0);

        $this->assertSame('obtainable', $result->getStatusText());
        $this->assertSame([$silver, $bronze], $this->fetchUnobtainable());
        $this->assertSame([[2, 0, 1], [1, 0, 0]], $this->fetchTitles());
        $this->assertSame(['GAME_OBTAINABLE', self::TITLE], $this->fetchChanges()[2]);
    }

    public function testChangesNothingWhenOneOfTheTrophiesIsMissing(): void
    {
        if ($this->fixture === null) {
            return;
        }

        try {
            new TrophyStatusService($this->fixture->database)->updateTrophies(
                [$this->fixture->trophyId(self::TITLE, 0), 999999999],
                TrophyMetaStatus::Unobtainable
            );
            $this->fail('Expected RuntimeException for a missing trophy.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Trophy not found: 999999999', $exception->getMessage());
        }

        $this->assertSame([], $this->fetchUnobtainable());
        $this->assertSame([], $this->fetchChanges());
    }

    /**
     * @return list<int>
     */
    private function fetchUnobtainable(): array
    {
        return $this->fixture
            ?->execute('SELECT trophy_id FROM trophy_meta WHERE status = 1 ORDER BY trophy_id')
            ->fetchAll(PDO::FETCH_COLUMN) ?? [];
    }

    /**
     * @return list<list<int>> bronze, silver and gold of each title
     */
    private function fetchTitles(): array
    {
        return $this->fixture
            ?->execute('SELECT bronze, silver, gold FROM trophy_title ORDER BY np_communication_id')
            ->fetchAll(PDO::FETCH_NUM) ?? [];
    }

    /**
     * @return list<list<string>> change type and NP communication ID of the game
     */
    private function fetchChanges(): array
    {
        return $this->fixture
            ?->execute(
                'SELECT psn100_change.change_type, trophy_title.np_communication_id
                FROM psn100_change
                LEFT JOIN trophy_title ON trophy_title.id = psn100_change.param_1
                ORDER BY psn100_change.id'
            )
            ->fetchAll(PDO::FETCH_NUM) ?? [];
    }
}
