<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Trophy;
use PSN100\TrophyAchiever;
use PSN100\TrophyService;
use PSN100\TrophyType;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class TrophyServiceMysqlTest extends TestCase
{
    private const int TROPHY_ID = 501;

    private ?PDO $database;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = MysqlTestDatabase::connect();
        $this->database?->beginTransaction();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->database?->rollBack();
    }

    public function testTheListsAreOrderedByDateAndEndWithThePlayersWithoutOne(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(3, 'no-time-b', 30, null);
        $this->seedAchiever(4, 'second', 20, '2024-01-02 10:00:00');
        $this->seedAchiever(5, 'first', 10000, '2024-01-01 10:00:00');
        $this->seedAchiever(1, 'third', 1, '2024-01-03 10:00:00');
        $this->seedAchiever(2, 'no-time-a', 40, null);

        // The query looks up the players in another order when the trophy is common.
        foreach ([0.0, 100.0] as $rarityPercent) {
            $achievers = $this->getAchievers($rarityPercent);

            $this->assertSame([
                'first' => ['first', 'second', 'third', 'no-time-a', 'no-time-b'],
                'latest' => ['third', 'second', 'first', 'no-time-b', 'no-time-a'],
            ], array_map(self::onlineIds(...), $achievers));
            $this->assertSame(
                ['2024-01-01 10:00:00', '2024-01-02 10:00:00', '2024-01-03 10:00:00', null, null],
                array_column($achievers['first'], 'earnedDate')
            );
        }
    }

    public function testAnAchieverHasWhatTheListShowsOfThePlayer(): void
    {
        if ($this->database === null) {
            return;
        }

        $this->seedAchiever(1, 'someone', 1, '2024-01-01 10:00:00');

        foreach ($this->getAchievers() as $achievers) {
            $player = $achievers[0]->player;
            $this->assertSame(['1', 'someone.png', 'se'], [$player->accountId, $player->avatarUrl, $player->country]);
            $this->assertTrue($player->hasHiddenTrophies);
        }
    }

    public function testEachListHasFiftyPlayers(): void
    {
        if ($this->database === null) {
            return;
        }

        foreach (range(1, 55) as $minute) {
            $this->seedAchiever(56 - $minute, 'player-' . $minute, $minute, sprintf('2024-01-01 10:%02d:00', $minute));
        }
        $this->seedAchiever(56, 'no-time', 1, null);

        $achievers = $this->getAchievers();

        $toOnlineId = static fn (int $minute): string => 'player-' . $minute;
        $this->assertSame(array_map($toOnlineId, range(1, 50)), self::onlineIds($achievers['first']));
        $this->assertSame(array_map($toOnlineId, range(55, 6)), self::onlineIds($achievers['latest']));
    }

    public function testPlayersWithTheSameDateAreOrderedByAccount(): void
    {
        if ($this->database === null) {
            return;
        }

        foreach ([20, 3, 100] as $accountId) {
            $this->seedAchiever($accountId, 'player-' . $accountId, $accountId, '2024-01-01 10:00:00');
        }

        $achievers = $this->getAchievers();

        $this->assertSame([
            'first' => ['player-3', 'player-20', 'player-100'],
            'latest' => ['player-100', 'player-20', 'player-3'],
        ], array_map(self::onlineIds(...), $achievers));
    }

    public function testOnlyRankedPlayersWhoHaveEarnedTheTrophyAreListed(): void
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

        $this->assertSame(['first' => [], 'latest' => []], $this->getAchievers());
    }

    /**
     * @return array{first: list<TrophyAchiever>, latest: list<TrophyAchiever>}
     */
    private function getAchievers(float $rarityPercent = 0.0): array
    {
        $trophy = new Trophy(
            new Game(1, 'Game'),
            self::TROPHY_ID,
            TrophyType::Bronze,
            'Trophy',
            rarityPercent: $rarityPercent,
        );

        return new TrophyService($this->database ?? throw new LogicException('No database.'))->getAchievers($trophy);
    }

    /**
     * @param list<TrophyAchiever> $achievers
     * @return list<string>
     */
    private static function onlineIds(array $achievers): array
    {
        return array_map(static fn (TrophyAchiever $achiever): string => $achiever->player->onlineId, $achievers);
    }

    private function seedAchiever(
        int $accountId,
        string $onlineId,
        int $ranking,
        ?string $earnedDate,
        int $earned = 1,
        int $trophyId = self::TROPHY_ID
    ): void {
        $this->database?->prepare(
            "INSERT INTO player (
                account_id, online_id, avatar_url, trophy_count_npwr, trophy_count_sony, country, plus, about_me
            ) VALUES (:account_id, :online_id, :avatar_url, 1, 2, 'se', 0, '')"
        )->execute([
            ':account_id' => $accountId,
            ':online_id' => $onlineId,
            ':avatar_url' => $onlineId . '.png',
        ]);

        $this->database?->prepare(
            'INSERT INTO player_ranking VALUES (:account_id, :ranking, 1, 1, 1, 1, 1)'
        )->execute([
            ':account_id' => $accountId,
            ':ranking' => $ranking,
        ]);

        $this->database?->prepare(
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
