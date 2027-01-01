<?php

declare(strict_types=1);

use PSN100\Merge\MergedTrophyCopier;

require_once __DIR__ . '/MergeTestCase.php';

final class MergedTrophyCopierTest extends MergeTestCase
{
    private MergedTrophyCopier $copier;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->copier = new MergedTrophyCopier($this->database);

        foreach ([self::PS4, self::PS5, self::MERGED] as $npCommunicationId) {
            $this->addGame($npCommunicationId, ['default' => ['First', 'Second', 'Third']]);
        }
    }

    public function testAPlayerHasTheBestOfAllVersions(): void
    {
        $early = '2024-01-01 00:00:00';
        $late = '2025-01-01 00:00:00';
        // Date, progress and earned in two versions, and in the merged game.
        $trophies = [
            [[$early, null, 1], [$late, null, 1], [$early, null, 1]],
            [[null, 5, 0], [$late, null, 1], [$late, 5, 1]],
            [[null, 5, 0], [null, 9, 0], [null, 9, 0]],
            // Sony doesn't always know when a trophy was earned.
            [[null, null, 1], [$early, 3, 0], [$early, 3, 1]],
            [[null, null, 1], [null, null, 1], [null, null, 1]],
        ];
        $players = [];

        foreach ($trophies as $number => [$one, $other]) {
            $this->earn(self::PS4, "1{$number}", $one);
            $this->earn(self::PS5, "1{$number}", $other);
            // It must not matter which version is copied first.
            $this->earn(self::PS4, "2{$number}", $other);
            $this->earn(self::PS5, "2{$number}", $one);
            array_push($players, "1{$number}", "2{$number}");
        }

        $expected = array_merge(...array_map(null, array_column($trophies, 2), array_column($trophies, 2)));
        $steps = [];
        $this->copier->copy(self::PS4, self::MERGED, [0 => 0], static function (int ...$step) use (&$steps): void {
            $steps[] = $step;
        });
        $this->copier->copy(self::PS5, self::MERGED, [0 => 0]);

        $this->assertSame($expected, $this->earnedBy($players, 0));
        $this->assertSame([[1, 1]], $steps);

        $this->connect(self::PS4, [0 => 0]);
        $this->connect(self::PS5, [0 => 0]);
        $this->copier->takeBack(self::PS4, self::MERGED, [0 => 0]);
        $this->assertSame($expected, $this->earnedBy($players, 0));

        foreach ($players as $player) {
            $this->addToGameList($player, self::PS4, self::PS5);
            $this->copier->replacePlayerTrophies(self::MERGED, $player);
        }

        $this->assertSame($expected, $this->earnedBy($players, 0));
    }

    public function testWhatAVersionNoLongerGivesIsTakenBackFromItsPlayers(): void
    {
        // Sony has changed the dates since they were saved in the merged game.
        $first = ['2020-01-01 00:00:00', null, 1];
        $ps4 = ['2024-04-04 00:00:00', null, 1];
        $ps5 = ['2025-05-05 00:00:00', null, 1];

        // Player 7 has both versions, player 8 and 9 have one each.
        foreach (['7' => [$ps4, $ps5], '8' => [$ps4, null], '9' => [null, $ps5]] as $player => $versions) {
            foreach (array_filter(array_combine([self::PS4, self::PS5], $versions)) as $version => $trophy) {
                $this->earn($version, (string) $player, $trophy, 1);
            }

            $this->earn(self::MERGED, (string) $player, $first, 0);
            $this->earn(self::MERGED, (string) $player, $first, 2);
        }

        $this->connect(self::PS4, [1 => 2]);
        $this->connect(self::PS5, [1 => 0]);

        $this->copier->takeBack(self::PS4, self::MERGED, [1 => 0]);

        $this->assertSame([$ps5, null, $first], $this->earnedBy(['7', '8', '9'], 0));
        $this->assertSame([$first, $first, $first], $this->earnedBy(['7', '8', '9'], 2));
    }

    public function testADeletedGameTakesItsTrophiesWithIt(): void
    {
        $this->earn(self::PS4, '7', ['2024-01-01 00:00:00', null, 1], 0);
        $this->earn(self::PS5, '7', ['2024-02-02 00:00:00', null, 1], 1);
        $this->earn(self::MERGED, '7', ['2024-01-01 00:00:00', null, 1], 0);
        $this->earn(self::MERGED, '8', ['2024-01-01 00:00:00', null, 1], 0);
        $this->connect(self::PS4, [0 => 0, 1 => 1]);
        $this->connect(self::PS5, [0 => 0, 1 => 1]);
        // The player has deleted the PlayStation 4 version.
        $this->addToGameList('7', self::PS5);

        $this->copier->replacePlayerTrophies(self::MERGED, '7');

        $this->assertSame(
            [1 => ['2024-02-02 00:00:00', null, 1]],
            $this->fixture->fetchTrophies(self::MERGED, '7')
        );
        $this->assertCount(1, $this->fixture->fetchTrophies(self::MERGED, '8'));
    }

    /**
     * @param array{string|null, int|null, int} $trophy date, progress and earned
     */
    private function earn(string $npCommunicationId, string $accountId, array $trophy, int $orderId = 0): void
    {
        $this->fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned) VALUES (?, ?, ?, ?, ?)',
            [$this->fixture->trophyId($npCommunicationId, $orderId), $accountId, ...$trophy]
        );
    }

    private function addToGameList(string $accountId, string ...$npCommunicationIds): void
    {
        foreach ($npCommunicationIds as $npCommunicationId) {
            new PSN100\TrophyCalculator($this->database)->recalculateScannedTitle(
                $npCommunicationId,
                $accountId,
                '2025-01-01 00:00:00'
            );
        }
    }

    /**
     * @param array<int, int> $connections
     */
    private function connect(string $child, array $connections): void
    {
        foreach ($connections as $childOrderId => $parentOrderId) {
            $this->fixture->execute(
                'INSERT INTO trophy_merge (
                    child_np_communication_id, child_order_id, parent_np_communication_id, parent_order_id
                ) VALUES (?, ?, ?, ?)',
                [$child, $childOrderId, self::MERGED, $parentOrderId]
            );
        }
    }

    /**
     * @param list<string> $accountIds
     * @return list<list<int|string|null>|null>
     */
    private function earnedBy(array $accountIds, int $orderId): array
    {
        return array_map(
            fn (string $accountId): ?array => $this->fixture->fetchTrophies(self::MERGED, $accountId)[$orderId] ?? null,
            $accountIds
        );
    }
}
