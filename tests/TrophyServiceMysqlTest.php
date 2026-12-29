<?php

declare(strict_types=1);

use PSN100\TrophyAchiever;
use PSN100\TrophyService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class TrophyServiceMysqlTest extends TestCase
{
    private const int TROPHY_ID = 501;

    private ?TrophyServiceTestDatabase $database;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = MysqlTestDatabase::connect() === null
            ? null
            : MysqlTestDatabase::openSecondConnection(TrophyServiceTestDatabase::class);
        $this->database?->beginTransaction();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->database?->rollBack();
    }

    public function testGetFirstAchieversOrdersByEarnedDateAscending(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(2, 'second', 20, '2024-01-02 10:00:00');
        $this->seedAchiever(1, 'first', 10000, '2024-01-01 10:00:00');
        $this->seedAchiever(3, 'no-time', 30, null);

        $achievers = $this->getFirstAchievers();

        $this->assertSame(['first', 'second', 'no-time'], $this->onlineIds($achievers));
        $this->assertSame([
            '2024-01-01 10:00:00',
            '2024-01-02 10:00:00',
            null,
        ], $this->earnedDates($achievers));
        $this->assertSame(['first.png', 'se'], [$achievers[0]->player->avatarUrl, $achievers[0]->player->country]);
        $this->assertTrue($achievers[0]->player->hasHiddenTrophies);
        $this->assertSame(2, $this->database->firstAchieverQueryCount);
    }

    public function testGetFirstAchieversCapsTimestampedResultsAndSkipsFallback(): void
    {
        if ($this->database === null) {
            return;
        }

        for ($i = 55; $i >= 1; $i--) {
            $this->seedAchiever(56 - $i, 'player-' . $i, $i, sprintf('2024-01-01 10:%02d:00', $i));
        }
        $this->seedAchiever(56, 'no-time', 1, null);

        $achievers = $this->getFirstAchievers();

        $this->assertSame(
            array_map(static fn (int $i): string => 'player-' . $i, range(1, 50)),
            $this->onlineIds($achievers)
        );
        $this->assertSame(1, $this->database->firstAchieverQueryCount);
    }

    public function testGetFirstAchieversFillsOnlyRemainingSlotsWhenTimestampedResultsTie(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(1, 'tied-a', 10000, '2024-01-02 10:00:00');
        $this->seedAchiever(2, 'tied-b', 10000, '2024-01-02 10:00:00');
        $this->seedAchiever(3, 'first', 10000, '2024-01-01 10:00:00');
        for ($i = 4; $i <= 55; $i++) {
            $this->seedAchiever($i, 'no-time-' . $i, 1, null);
        }

        $achievers = $this->getFirstAchievers();

        $this->assertCount(50, $achievers);
        $this->assertSame('first', $achievers[0]->player->onlineId);
        $tiedPlayers = [$achievers[1]->player->onlineId, $achievers[2]->player->onlineId];
        sort($tiedPlayers);
        $this->assertSame(['tied-a', 'tied-b'], $tiedPlayers);
        $this->assertSame(
            array_fill(0, 47, null),
            $this->earnedDates(array_slice($achievers, 3))
        );
        $this->assertCount(50, array_unique($this->onlineIds($achievers)));
    }

    public function testGetFirstAchieversCanFillTheEntireListWithNullTimestamps(): void
    {
        if ($this->database === null) {
            return;
        }

        for ($i = 1; $i <= 55; $i++) {
            $this->seedAchiever($i, 'no-time-' . $i, 1, null);
        }

        $achievers = $this->getFirstAchievers();

        $this->assertSame(array_fill(0, 50, null), $this->earnedDates($achievers));
        $this->assertCount(50, array_unique($this->onlineIds($achievers)));
    }

    public function testGetFirstAchieversReturnsNoPlayersWhenAllRowsAreIneligible(): void
    {
        if ($this->database === null) {
            return;
        }

        $date = '2024-01-01 10:00:00';
        $this->seedAchiever(1, 'outside-ranking', 10001, $date);
        $this->seedAchiever(2, 'outside-no-time', 10001, null);
        $this->seedAchiever(3, 'unearned', 1, $date, earned: 0);
        $this->seedAchiever(4, 'unearned-no-time', 1, null, earned: 0);
        $this->seedAchiever(5, 'different-trophy', 1, $date, trophyId: self::TROPHY_ID + 1);
        $this->seedAchiever(6, 'different-title', 1, null, trophyId: self::TROPHY_ID + 2);

        $this->assertSame([], $this->getFirstAchievers());
    }

    public function testGetFirstAchieversExcludesPreviouslySelectedAccountsFromFallback(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(1, 'changed-time', 1, '2024-01-01 10:00:00');
        for ($i = 2; $i <= 50; $i++) {
            $this->seedAchiever($i, 'no-time-' . $i, 1, null);
        }
        $this->database->beforeFallback = function (): void {
            $this->database->exec('UPDATE trophy_earned SET earned_date = NULL WHERE account_id = 1');
        };

        $achievers = $this->getFirstAchievers();

        $this->assertCount(50, $achievers);
        $this->assertSame('changed-time', $achievers[0]->player->onlineId);
        $this->assertSame('2024-01-01 10:00:00', $achievers[0]->earnedDate);
        $this->assertCount(50, array_unique($this->onlineIds($achievers)));
    }

    public function testGetLatestAchieversOrdersByEarnedDateDescending(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(1, 'first', 10, '2024-01-01 10:00:00');
        $this->seedAchiever(2, 'second', 20, '2024-01-02 10:00:00');

        $service = new TrophyService($this->database);
        $achievers = $service->getLatestAchievers(self::TROPHY_ID);

        $this->assertCount(2, $achievers);
        $this->assertSame('second', $achievers[0]->player->onlineId);
        $this->assertSame('first', $achievers[1]->player->onlineId);
    }

    /** @return list<TrophyAchiever> */
    private function getFirstAchievers(): array
    {
        return new TrophyService($this->database)->getFirstAchievers(self::TROPHY_ID);
    }

    /**
     * @param list<TrophyAchiever> $achievers
     * @return list<string>
     */
    private function onlineIds(array $achievers): array
    {
        return array_map(static fn (TrophyAchiever $achiever): string => $achiever->player->onlineId, $achievers);
    }

    /**
     * @param list<TrophyAchiever> $achievers
     * @return list<?string>
     */
    private function earnedDates(array $achievers): array
    {
        return array_map(static fn (TrophyAchiever $achiever): ?string => $achiever->earnedDate, $achievers);
    }

    private function seedAchiever(
        int $accountId,
        string $onlineId,
        int $ranking,
        ?string $earnedDate,
        int $earned = 1,
        int $trophyId = self::TROPHY_ID
    ): void {
        $this->database->prepare(
            "INSERT INTO player (
                account_id, online_id, avatar_url, trophy_count_npwr, trophy_count_sony, country, plus, about_me
            ) VALUES (:account_id, :online_id, :avatar_url, 1, 2, 'se', 0, '')"
        )->execute([
            ':account_id' => $accountId,
            ':online_id' => $onlineId,
            ':avatar_url' => $onlineId . '.png',
        ]);

        $this->database->prepare(
            'INSERT INTO player_ranking VALUES (:account_id, :ranking, 1, 1, 1, 1, 1)'
        )->execute([
            ':account_id' => $accountId,
            ':ranking' => $ranking,
        ]);

        $this->database->prepare(
            'INSERT INTO trophy_earned (trophy_id, account_id, earned, earned_date)
             VALUES (:trophy_id, :account_id, :earned, :earned_date)'
        )->execute([
            ':trophy_id' => $trophyId,
            ':account_id' => $accountId,
            ':earned' => $earned,
            ':earned_date' => $earnedDate,
        ]);
    }
}

final class TrophyServiceTestDatabase extends PDO
{
    public int $firstAchieverQueryCount = 0;

    public ?Closure $beforeFallback = null;

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'FROM trophy_earned te')) {
            $this->firstAchieverQueryCount++;
            if (str_contains($query, 'te.earned_date IS NULL') && $this->beforeFallback !== null) {
                ($this->beforeFallback)();
            }
        }

        return parent::prepare($query, $options);
    }
}
