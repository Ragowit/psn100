<?php

declare(strict_types=1);

use PSN100\Admin\CallableTrophyMergeProgressListener;
use PSN100\GameAvailabilityStatus;
use PSN100\TrophyMergeMethod;
use PSN100\TrophyMergeService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class TrophyMergeServiceTest extends TestCase
{
    private const string CHILD = 'NPWR00001_00';
    private const string OTHER_CHILD = 'NPWR00002_00';
    private const string PARENT = 'MERGE_000001';
    private const string OTHER_PARENT = 'MERGE_000002';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();
        $this->fixture = $database === null ? null : new MysqlTrophyFixture($database);

        foreach ([self::CHILD, self::OTHER_CHILD, self::PARENT, self::OTHER_PARENT] as $title) {
            $this->fixture?->addTitle($title, ['default' => ['bronze', 'bronze', 'silver']]);
        }
    }

    public function testMergingGamesCombinesWhatTheirPlayersHaveEarned(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->earn(self::CHILD, '7', [0 => '2024-01-01 00:00:00', 1 => null, 2 => '2024-03-03 00:00:00']);
        $this->fixture->earn(self::PARENT, '7', [1 => '2022-02-02 00:00:00', 2 => '2025-01-01 00:00:00']);
        $this->addTitlePlayer(self::CHILD, '7', '2024-03-04 00:00:00');
        $this->addTitlePlayer(self::CHILD, '8', '2024-05-05 00:00:00');
        $this->addTitlePlayer(self::PARENT, '7', '2025-01-02 00:00:00');
        $progress = [];

        $message = $this->service()->mergeGames(
            $this->gameId(self::CHILD),
            $this->gameId(self::PARENT),
            TrophyMergeMethod::Order,
            new CallableTrophyMergeProgressListener(
                static function (int $percent, string $message) use (&$progress): void {
                    $progress[$message] = $percent;
                }
            )
        );

        $this->assertSame('The games have been merged.', $message);
        $this->assertSame([GameAvailabilityStatus::MERGED->value, self::PARENT], $this->fetchMeta(self::CHILD));
        $this->assertSame(3, $this->countMappings(self::PARENT));
        $this->assertSame(
            [2, 1, 0, 0, 100, '2025-01-02 00:00:00', '2022-02-02 00:00:00', '2024-03-03 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PARENT, '7')
        );
        $this->assertSame(
            [0, 0, 0, 0, 0, '2024-05-05 00:00:00', null, null],
            $this->fixture->fetchTitlePlayer(self::PARENT, '8')
        );
        $this->assertSame(92, $progress['Updating player progress… (2/2)'] ?? null);
        $this->assertSame(100, $progress['Merge process complete.'] ?? null);
        $this->assertSame(
            'GAME_MERGE',
            $this->fixture->fetchValue('SELECT change_type FROM psn100_change WHERE param_1 = ? AND param_2 = ?', [
                $this->gameId(self::CHILD),
                $this->gameId(self::PARENT),
            ])
        );
    }

    public function testGamesWithoutMatchingTrophiesAreNotMerged(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->execute("UPDATE trophy SET group_id = '001' WHERE np_communication_id = ?", [self::CHILD]);

        $this->assertMergeFails(
            'None of the trophies match, so the games were not merged.',
            fn (): string => $this->mergeGames(self::CHILD, self::PARENT)
        );
        $this->assertSame([GameAvailabilityStatus::NORMAL->value, null], $this->fetchMeta(self::CHILD));
    }

    public function testInterruptedMergeLeavesNothingBehind(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->earn(self::CHILD, '7', [0 => '2024-01-01 00:00:00']);
        $this->addTitlePlayer(self::CHILD, '7', '2024-03-04 00:00:00');

        $this->assertMergeFails(
            'Interrupted.',
            fn (): string => $this->service()->mergeGames(
                $this->gameId(self::CHILD),
                $this->gameId(self::PARENT),
                TrophyMergeMethod::Order,
                new CallableTrophyMergeProgressListener(
                    static fn (int $percent): null => $percent < 94 ? null : throw new RuntimeException('Interrupted.')
                )
            )
        );

        $this->assertSame([GameAvailabilityStatus::NORMAL->value, null], $this->fetchMeta(self::CHILD));
        $this->assertSame(0, $this->countMappings(self::PARENT));
        $this->assertSame(1, $this->fixture->fetchValue('SELECT COUNT(*) FROM trophy_earned'));
        $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::PARENT, '7'));
    }

    public function testMergingSpecificTrophiesUpdatesThePlayersOfEachChild(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->execute("UPDATE trophy_title SET platform = 'PS4' WHERE np_communication_id = ?", [self::CHILD]);
        $this->fixture->earn(self::CHILD, '7', [0 => '2024-01-01 00:00:00']);
        $this->fixture->earn(self::OTHER_CHILD, '8', [2 => '2024-02-02 00:00:00']);
        $this->addTitlePlayer(self::CHILD, '7', '2024-01-01 00:00:00');
        $this->addTitlePlayer(self::OTHER_CHILD, '8', '2024-02-02 00:00:00');

        $message = $this->mergeTrophies([self::CHILD => 0, self::OTHER_CHILD => 2], self::PARENT, 2);

        $this->assertSame('The trophies have been merged.', $message);
        $this->assertSame([GameAvailabilityStatus::MERGED->value, self::PARENT], $this->fetchMeta(self::CHILD));
        $this->assertSame([GameAvailabilityStatus::MERGED->value, self::PARENT], $this->fetchMeta(self::OTHER_CHILD));
        $this->assertSame(2, $this->countMappings(self::PARENT));
        $this->assertSame(
            'PS4,PS5',
            $this->fixture->fetchValue('SELECT platform FROM trophy_title WHERE np_communication_id = ?', [self::PARENT])
        );
        $this->assertSame(
            [0, 1, 0, 0, 50, '2024-01-01 00:00:00', '2024-01-01 00:00:00', '2024-01-01 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PARENT, '7')
        );
        $this->assertSame(
            [0, 1, 0, 0, 50, '2024-02-02 00:00:00', '2024-02-02 00:00:00', '2024-02-02 00:00:00'],
            $this->fixture->fetchTitlePlayer(self::PARENT, '8')
        );
    }

    public function testMoreTrophiesOfAChildCanBeMergedIntoTheSameParentButNotIntoAnother(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->mergeTrophies([self::CHILD => 0], self::PARENT, 0);
        $this->mergeTrophies([self::CHILD => 1], self::PARENT, 1);
        $this->assertSame(2, $this->countMappings(self::PARENT));

        $message = 'A child game can only have one parent. This game is already merged into MERGE_000001.';
        $this->assertMergeFails($message, fn (): string => $this->mergeTrophies([self::CHILD => 2], self::OTHER_PARENT, 2));
        $this->assertMergeFails($message, fn (): string => $this->mergeGames(self::CHILD, self::OTHER_PARENT));

        $this->assertSame([GameAvailabilityStatus::MERGED->value, self::PARENT], $this->fetchMeta(self::CHILD));
        $this->assertSame(0, $this->countMappings(self::OTHER_PARENT));
    }

    public function testChildWithConflictingMappingsMustBeRepairedFirst(): void
    {
        if ($this->fixture === null) {
            return;
        }

        // From before the rule of one parent: trophies of the same child mapped to two parents.
        $this->fixture->execute(
            "INSERT INTO trophy_merge VALUES
                (?, 'default', 0, 'MERGE_000001', 'default', 0),
                (?, 'default', 1, 'MERGE_000002', 'default', 0)",
            [self::CHILD, self::CHILD]
        );

        $this->assertMergeFails(
            'A child game can only have one parent. This game has conflicting merge mappings to '
            . 'MERGE_000001, MERGE_000002 and must be repaired before continuing.',
            fn (): string => $this->mergeTrophies([self::CHILD => 2], self::PARENT, 2)
        );
    }

    public function testChildWithAnotherParentInItsMetadataMustBeRepairedFirst(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->execute(
            'UPDATE trophy_title_meta SET parent_np_communication_id = ?, status = 2 WHERE np_communication_id = ?',
            [self::PARENT, self::CHILD]
        );
        $this->fixture->execute(
            "INSERT INTO trophy_merge VALUES (?, 'default', 0, 'MERGE_000002', 'default', 0)",
            [self::CHILD]
        );

        $this->assertMergeFails(
            'A child game can only have one parent. This game has conflicting parents MERGE_000001 and '
            . 'MERGE_000002 and must be repaired before continuing.',
            fn (): string => $this->mergeTrophies([self::CHILD => 2], self::PARENT, 2)
        );
    }

    /**
     * @param Closure(): string $merge
     */
    private function assertMergeFails(string $message, Closure $merge): void
    {
        try {
            $merge();
        } catch (RuntimeException | InvalidArgumentException $exception) {
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail('Expected the merge to fail.');
    }

    private function mergeGames(string $child, string $parent): string
    {
        return $this->service()->mergeGames($this->gameId($child), $this->gameId($parent), TrophyMergeMethod::Order);
    }

    /**
     * @param array<string, int> $childTrophies order id by title
     */
    private function mergeTrophies(array $childTrophies, string $parent, int $parentOrderId): string
    {
        $childTrophyIds = array_map(
            fn (string $title, int $orderId): int => (int) $this->fixture?->trophyId($title, $orderId),
            array_keys($childTrophies),
            array_values($childTrophies)
        );

        return $this->service()->mergeSpecificTrophies(
            (int) $this->fixture?->trophyId($parent, $parentOrderId),
            $childTrophyIds
        );
    }

    private function service(): TrophyMergeService
    {
        return new TrophyMergeService($this->fixture->database);
    }

    private function gameId(string $npCommunicationId): int
    {
        return (int) $this->fixture->fetchValue('SELECT id FROM trophy_title WHERE np_communication_id = ?', [
            $npCommunicationId,
        ]);
    }

    private function addTitlePlayer(string $npCommunicationId, string $accountId, string $lastUpdatedDate): void
    {
        $this->fixture->execute(
            'INSERT INTO trophy_title_player
                (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date)
            VALUES (?, ?, 0, 0, 0, 0, 0, ?)',
            [$npCommunicationId, $accountId, $lastUpdatedDate]
        );
    }

    /**
     * @return array{int, string|null} status and parent
     */
    private function fetchMeta(string $npCommunicationId): array
    {
        return $this->fixture
            ->execute('SELECT status, parent_np_communication_id FROM trophy_title_meta WHERE np_communication_id = ?', [
                $npCommunicationId,
            ])
            ->fetch(PDO::FETCH_NUM);
    }

    private function countMappings(string $parentNpCommunicationId): int
    {
        return (int) $this->fixture->fetchValue(
            'SELECT COUNT(*) FROM trophy_merge WHERE parent_np_communication_id = ?',
            [$parentNpCommunicationId]
        );
    }
}
