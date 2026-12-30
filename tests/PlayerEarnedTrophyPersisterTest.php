<?php

declare(strict_types=1);

use PSN100\Cron\PlayerEarnedTrophyPersister;
use PSN100\PlayStation\UserTrophy;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerEarnedTrophyPersisterTest extends MysqlTestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string OTHER_TITLE = 'NPWR00002_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string ACCOUNT_ID = '9223372036854775808';

    private MysqlTrophyFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->fixture->addPlayer(self::ACCOUNT_ID);

        foreach ([self::TITLE, self::OTHER_TITLE, self::MERGED_TITLE] as $title) {
            $this->fixture->addTitle($title, ['default' => ['gold', 'gold'], '001' => ['gold', 'gold']]);
        }

        $this->fixture->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture->addMerge(self::OTHER_TITLE, self::MERGED_TITLE);
    }

    public function testSavesEarnedAndStartedTrophiesInTheTitleAndItsMergeParent(): void
    {
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2020-01-01 10:00:00'),
            new UserTrophy(1, false, '', null),
            new UserTrophy(2, false, '0', null),
            new UserTrophy(3, false, '55', null),
        );

        $expected = [0 => ['2020-01-01 10:00:00', null, 1], 3 => [null, 55, 0]];
        $this->assertSame($expected, $this->fetchTrophies(self::TITLE));
        $this->assertSame($expected, $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([], $this->fetchTrophies(self::OTHER_TITLE));
        $this->assertSame(
            [self::ACCOUNT_ID],
            $this->fixture->execute('SELECT DISTINCT account_id FROM trophy_earned')->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function testStartedTrophyIsEarnedLater(): void
    {
        $this->persist(self::TITLE, new UserTrophy(0, false, '55', null), new UserTrophy(1, false, '7', null));
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '100', '2020-01-01 10:00:00'),
            new UserTrophy(1, false, '8', null)
        );

        $this->assertSame(
            [0 => ['2020-01-01 10:00:00', 100, 1], 1 => [null, 8, 0]],
            $this->fetchTrophies(self::TITLE)
        );
    }

    public function testEarnedTrophyKeepsItsDateAndStaysEarned(): void
    {
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2020-01-01 10:00:00'),
            new UserTrophy(1, true, '100', '2020-02-02 10:00:00')
        );
        $this->persist(
            self::TITLE,
            new UserTrophy(0, true, '', '2019-01-01 10:00:00'),
            new UserTrophy(1, false, '100', null)
        );

        $expected = [0 => ['2020-01-01 10:00:00', null, 1], 1 => ['2020-02-02 10:00:00', 100, 1]];
        $this->assertSame($expected, $this->fetchTrophies(self::TITLE));
        $this->assertSame($expected, $this->fetchTrophies(self::MERGED_TITLE));
    }

    public function testSavesNothingWhenATrophyIsNotInTheCatalog(): void
    {
        try {
            $this->persist(
                self::TITLE,
                new UserTrophy(0, true, '', '2020-01-01 10:00:00'),
                new UserTrophy(9, true, '', '2020-01-01 10:00:00')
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
        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01 10:00:00'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, false, '55', null));

        $this->assertSame([0 => ['2020-01-01 10:00:00', 55, 1]], $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([0 => [null, 55, 0]], $this->fetchTrophies(self::OTHER_TITLE));
    }

    public function testMergeParentTakesItsDateWhenAStartedChildIsEarnedLater(): void
    {
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, false, '55', null));
        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01 10:00:00'));

        $this->assertSame([0 => ['2020-01-01 10:00:00', 55, 1]], $this->fetchTrophies(self::MERGED_TITLE));
    }

    public function testMergeParentKeepsTheEarliestDateAndTheHighestProgress(): void
    {
        $this->persist(self::TITLE, new UserTrophy(0, true, '100', '2022-01-01 10:00:00'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, true, '80', '2021-01-01 10:00:00'));
        $this->assertSame([0 => ['2021-01-01 10:00:00', 100, 1]], $this->fetchTrophies(self::MERGED_TITLE));

        $this->persist(self::TITLE, new UserTrophy(0, true, '100', '2022-01-01 10:00:00'));
        $this->assertSame([0 => ['2021-01-01 10:00:00', 100, 1]], $this->fetchTrophies(self::MERGED_TITLE));
    }

    public function testMergeParentKeepsItsDateWhenAnotherChildIsEarnedWithoutOne(): void
    {
        $this->persist(self::TITLE, new UserTrophy(0, true, '', '2020-01-01 10:00:00'));
        $this->persist(self::OTHER_TITLE, new UserTrophy(0, true, '', null));

        $this->assertSame([0 => ['2020-01-01 10:00:00', null, 1]], $this->fetchTrophies(self::MERGED_TITLE));
        $this->assertSame([0 => [null, null, 1]], $this->fetchTrophies(self::OTHER_TITLE));
    }

    private function persist(string $npCommunicationId, UserTrophy ...$trophies): void
    {
        if ($this->fixture !== null) {
            (new PlayerEarnedTrophyPersister($this->database))
                ->persistTrophies($npCommunicationId, self::ACCOUNT_ID, array_values($trophies));
        }
    }

    /**
     * @return array<int, list<int|string|null>> date, progress and earned by order id
     */
    private function fetchTrophies(string $npCommunicationId): array
    {
        return $this->fixture->fetchTrophies($npCommunicationId, self::ACCOUNT_ID) ?? [];
    }
}
