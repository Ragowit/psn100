<?php

declare(strict_types=1);

use PSN100\Cron\PlayerEarnedTrophyPersister;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

/**
 * A merge parent combines its children: earned if any child is, with the earliest date and the
 * highest progress.
 */
final class PlayerEarnedTrophyPersisterMysqlTest extends TestCase
{
    private const string ACCOUNT_ID = '9223372036854775808';

    private ?PDO $database = null;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = MysqlTestDatabase::connect();
        $this->database?->exec(
            <<<'SQL'
            INSERT INTO player (account_id, online_id, country, plus, about_me) VALUES (9223372036854775808, 'tester', 'se', 0, '');
            INSERT INTO trophy (id, np_communication_id, group_id, order_id, hidden, type, name, detail, icon_url) VALUES
                (1, 'NPWR00001_00', 'default', 0, 0, 'gold', 'PS4', '', ''),
                (2, 'NPWR00002_00', 'default', 0, 0, 'gold', 'PS5', '', ''),
                (3, 'MERGE_000001', 'default', 0, 0, 'gold', 'Merged', '', '');
            INSERT INTO trophy_merge (child_np_communication_id, child_group_id, child_order_id, parent_np_communication_id, parent_group_id, parent_order_id) VALUES
                ('NPWR00001_00', 'default', 0, 'MERGE_000001', 'default', 0),
                ('NPWR00002_00', 'default', 0, 'MERGE_000001', 'default', 0)
            SQL
        );
    }

    public function testParentKeepsItsDateWhenAnotherChildIsOnlyStarted(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->persist('NPWR00001_00', true, '', '2020-01-01T10:00:00Z');
        $this->persist('NPWR00002_00', false, '55', '');

        $this->assertSame(['2020-01-01 10:00:00', 55, 1], $this->fetchEarned(3));
        $this->assertSame([null, 55, 0], $this->fetchEarned(2));
    }

    public function testParentTakesItsDateWhenAStartedChildIsEarnedLater(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->persist('NPWR00002_00', false, '55', '');
        $this->persist('NPWR00001_00', true, '', '2020-01-01T10:00:00Z');

        $this->assertSame(['2020-01-01 10:00:00', 55, 1], $this->fetchEarned(3));
    }

    public function testParentKeepsTheEarliestDateAndTheHighestProgress(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->persist('NPWR00001_00', true, '100', '2022-01-01T10:00:00Z');
        $this->persist('NPWR00002_00', true, '80', '2021-01-01T10:00:00Z');
        $this->assertSame(['2021-01-01 10:00:00', 100, 1], $this->fetchEarned(3));

        $this->persist('NPWR00001_00', true, '100', '2022-01-01T10:00:00Z');
        $this->assertSame(['2021-01-01 10:00:00', 100, 1], $this->fetchEarned(3));
    }

    public function testParentKeepsItsDateWhenAnotherChildIsEarnedWithoutOne(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->persist('NPWR00001_00', true, '', '2020-01-01T10:00:00Z');
        $this->persist('NPWR00002_00', true, '', '');

        $this->assertSame(['2020-01-01 10:00:00', null, 1], $this->fetchEarned(3));
        $this->assertSame([null, null, 1], $this->fetchEarned(2));
    }

    private function persist(string $npCommunicationId, bool $earned, string $progress, string $earnedDate): void
    {
        if ($this->database !== null) {
            new PlayerEarnedTrophyPersister($this->database)
                ->persistEarnedTrophy($npCommunicationId, 'default', 0, self::ACCOUNT_ID, $earned, $progress, $earnedDate);
        }
    }

    /**
     * @return list<mixed> earned_date, progress and earned
     */
    private function fetchEarned(int $trophyId): array
    {
        return $this->database
            ?->query("SELECT earned_date, progress, earned FROM trophy_earned WHERE trophy_id = {$trophyId}")
            ->fetch(PDO::FETCH_NUM) ?: [];
    }
}
