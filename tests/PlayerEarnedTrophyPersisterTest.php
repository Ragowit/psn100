<?php

declare(strict_types=1);

use PSN100\Cron\PlayerEarnedTrophyPersister;
use PSN100\PlayStation\UserTrophy;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerEarnedTrophyPersisterTest extends TestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string OTHER_TITLE = 'NPWR00002_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string ACCOUNT_ID = '9223372036854775808';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();

        if ($database === null) {
            return;
        }

        $this->fixture = new MysqlTrophyFixture($database);
        $this->fixture->addPlayer(self::ACCOUNT_ID);

        foreach ([self::TITLE, self::OTHER_TITLE, self::MERGED_TITLE] as $title) {
            $this->fixture->addTitle($title, ['default' => ['gold', 'gold'], '001' => ['gold', 'gold']]);
        }

        $this->fixture->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture->addMerge(self::OTHER_TITLE, self::MERGED_TITLE);
    }

    public function testSavesEarnedAndStartedTrophiesInTheTitleAndItsMergeParent(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'),
            new UserTrophy(1, false, '', ''),
            new UserTrophy(2, false, '0', ''),
            new UserTrophy(3, false, '55', ''),
        );

        $expected = [0 => ['2020-01-01 10:00:00', null, 1], 3 => [null, 55, 0]];
        $this->assertSame($expected, $this->fetchTrophies(self::TITLE));
        $this->assertSame($expected, $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([], $this->fetchTrophies(self::OTHER_TITLE));
        $this->assertSame(
            [self::ACCOUNT_ID, 1],
            $this->fixture->execute(
                'SELECT DISTINCT te.account_id, p.trophy_count_npwr
                FROM trophy_earned te JOIN player p ON p.account_id = te.account_id'
            )->fetch(PDO::FETCH_NUM)
        );
    }

    public function testStartedTrophyIsEarnedLater(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(self::TITLE, new UserTrophy(0, false, '55', ''), new UserTrophy(1, false, '7', ''));
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '100', '2020-01-01T10:00:00Z'),
            new UserTrophy(1, false, '8', '')
        );

        $this->assertSame(
            [0 => ['2020-01-01 10:00:00', 100, 1], 1 => [null, 8, 0]],
            $this->fetchTrophies(self::TITLE)
        );
        $this->assertSame(1, $this->fixture->fetchValue('SELECT trophy_count_npwr FROM player'));
    }

    public function testEarnedTrophyKeepsItsDateAndStaysEarned(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'),
            new UserTrophy(1, true, '100', '2020-02-02T10:00:00Z')
        );
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2021-01-01T10:00:00Z'),
            new UserTrophy(1, false, '100', '')
        );

        $this->assertSame(
            [0 => ['2020-01-01 10:00:00', null, 1], 1 => ['2020-02-02 10:00:00', 100, 1]],
            $this->fetchTrophies(self::TITLE)
        );
        $this->assertSame(2, $this->fixture->fetchValue('SELECT trophy_count_npwr FROM player'));
    }

    public function testSavesNothingWhenATrophyIsNotInTheCatalog(): void
    {
        if ($this->fixture === null) {
            return;
        }

        try {
            $this->persist(
                self::TITLE,
                new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'),
                new UserTrophy(9, true, '', '2020-01-01T10:00:00Z')
            );
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('NPWR00001_00/9 does not exist', $exception->getMessage());
            $this->assertSame([], $this->fetchTrophies(self::TITLE));

            return;
        }

        $this->fail('Expected an exception.');
    }

    public function testMergeParentKeepsItsDateWhenAnotherChildIsOnlyStarted(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, false, '55', ''));

        $this->assertSame([0 => ['2020-01-01 10:00:00', 55, 1]], $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([0 => [null, 55, 0]], $this->fetchTrophies(self::OTHER_TITLE));
    }

    public function testMergeParentTakesItsDateWhenAStartedChildIsEarnedLater(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(self::OTHER_TITLE, new UserTrophy(0, false, '55', ''));
        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'));

        $this->assertSame([0 => ['2020-01-01 10:00:00', 55, 1]], $this->fetchTrophies(self::MERGED_TITLE));
    }

    public function testMergeParentKeepsTheEarliestDateAndTheHighestProgress(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(self::TITLE, new UserTrophy(0, true, '100', '2022-01-01T10:00:00Z'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, true, '80', '2021-01-01T10:00:00Z'));
        $this->assertSame([0 => ['2021-01-01 10:00:00', 100, 1]], $this->fetchTrophies(self::MERGED_TITLE));

        $this->persist(self::TITLE, new UserTrophy(0, true, '100', '2022-01-01T10:00:00Z'));
        $this->assertSame([0 => ['2021-01-01 10:00:00', 100, 1]], $this->fetchTrophies(self::MERGED_TITLE));
    }

    public function testMergeParentKeepsItsDateWhenAnotherChildIsEarnedWithoutOne(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01T10:00:00Z'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, true, '', ''));

        $this->assertSame([0 => ['2020-01-01 10:00:00', null, 1]], $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([0 => [null, null, 1]], $this->fetchTrophies(self::OTHER_TITLE));
    }

    private function persist(string $npCommunicationId, UserTrophy ...$trophies): void
    {
        if ($this->fixture !== null) {
            (new PlayerEarnedTrophyPersister($this->fixture->database))
                ->persistTrophies($npCommunicationId, self::ACCOUNT_ID, array_values($trophies));
        }
    }

    /**
     * @return array<int, list<int|string|null>> date, progress and earned by order id
     */
    private function fetchTrophies(string $npCommunicationId): array
    {
        return $this->fixture?->fetchTrophies($npCommunicationId, self::ACCOUNT_ID) ?? [];
    }
}
