<?php

declare(strict_types=1);

use PSN100\Cron\PlayerEarnedTrophyPersister;
use PSN100\Cron\PlayerScanTrophyProgressSynchronizer;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\UserTrophy;
use PSN100\Psn100Logger;
use PSN100\TrophyCalculator;
use PSN100\TrophyMergeMethod;
use PSN100\TrophyMergeService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanTrophyProgressSynchronizerTest extends TestCase
{
    private const string TITLE = 'NPWR12345_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string LARGE_ACCOUNT_ID = '9223372036854775808';

    private ?MysqlTrophyFixture $fixture = null;

    #[\Override]
    protected function setUp(): void
    {
        $database = MysqlTestDatabase::connect();
        $this->fixture = $database === null ? null : new MysqlTrophyFixture($database);
    }

    public function testSavesEarnedAndStartedTrophiesAndThenTheTotals(): void
    {
        if ($this->fixture === null) {
            return;
        }

        // Trophy 2 is in the catalog but not in the player's version of the title, and the other way round for 9.
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze'], '001' => ['bronze', 'bronze', 'bronze']]);

        $this->synchronize($this->fixture->database, [
            new UserTrophy(0, true, '', '2024-06-15T10:30:00Z'),
            new UserTrophy(1, false, '5', ''),
            new UserTrophy(3, false, '0', ''),
            new UserTrophy(9, false, '', ''),
        ]);

        $this->assertSame(
            [
                [0, self::LARGE_ACCOUNT_ID, '2024-06-15 10:30:00', null, 1],
                [1, self::LARGE_ACCOUNT_ID, null, 5, 0],
            ],
            $this->fixture->execute(
                'SELECT t.order_id, te.account_id, te.earned_date, te.progress, te.earned
                FROM trophy_earned te JOIN trophy t ON t.id = te.trophy_id
                ORDER BY t.order_id'
            )->fetchAll(PDO::FETCH_NUM)
        );
        $this->assertSame(
            [1, 0, 0, 0, 25, '2024-06-16 08:00:00', '2024-06-15 10:30:00', '2024-06-15 10:30:00'],
            $this->fixture->fetchTitlePlayer(self::TITLE, self::LARGE_ACCOUNT_ID)
        );
    }

    public function testMergedTitleGetsTheTrophiesAndTheTotalsAsWell(): void
    {
        if ($this->fixture === null) {
            return;
        }

        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'bronze']]);
        $this->fixture->addTitle(self::MERGED_TITLE, ['default' => ['bronze', 'bronze']]);
        $this->fixture->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture->earn(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID, [1 => '2023-01-01 00:00:00']);

        $this->synchronize($this->fixture->database, [
            new UserTrophy(0, true, '', '2024-06-15T10:30:00Z'),
        ]);

        $this->assertSame(
            [2, 0, 0, 0, 100, '2024-06-16 08:00:00', '2023-01-01 00:00:00', '2024-06-15 10:30:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID)
        );
    }

    public function testMergeDuringTheScanGivesThePlayerTheMergedTitleAsWell(): void
    {
        foreach (['INSERT INTO trophy_earned', 'INSERT INTO trophy_title_player'] as $statement) {
            $this->setUp();
            if ($this->fixture === null) {
                return;
            }

            $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'bronze']]);
            $this->fixture->addTitle(self::MERGED_TITLE, ['default' => ['bronze', 'bronze']]);
            $merge = new TrophyMergeService($this->fixture->database);
            $scan = MysqlTestDatabase::openSecondConnection(
                PlayerScanTrophyProgressSynchronizerTestInterruptedPdo::class
            );
            $scan->interruptBefore($statement, fn (): string => $merge->mergeGames(
                (int) $this->fixture?->fetchValue('SELECT MIN(id) FROM trophy_title'),
                (int) $this->fixture?->fetchValue('SELECT MAX(id) FROM trophy_title'),
                TrophyMergeMethod::Order
            ));

            $this->synchronize($scan, [new UserTrophy(0, true, '', '2024-06-15T10:30:00Z')]);

            $this->assertSame(
                [1, 0, 0, 0, 50, '2024-06-16 08:00:00', '2024-06-15 10:30:00', '2024-06-15 10:30:00'],
                $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID),
                "A merge right before {$statement}."
            );
        }
    }

    public function testRetryNotFoundReturnsResultAfterTransientNotFound(): void
    {
        $retryMethod = new ReflectionMethod(PlayerScanTrophyProgressSynchronizer::class, 'retryNotFound');

        $attempts = 0;
        $result = $retryMethod->invoke(
            $this->createSynchronizer(new PDO('sqlite::memory:')),
            function () use (&$attempts): string {
                $attempts++;

                if ($attempts < 2) {
                    throw new PsnNotFoundException('temporary', new PsnHttpResponse(404, [], ''));
                }

                return 'ok';
            },
            'test operation'
        );

        $this->assertSame('ok', $result);
        $this->assertSame(2, $attempts);
    }

    /**
     * @param list<UserTrophy> $trophies
     */
    private function synchronize(PDO $database, array $trophies): void
    {
        $this->createSynchronizer($database)->synchronizeTrophyProgress(
            new PlayerScanTrophyProgressSynchronizerTestUser(self::LARGE_ACCOUNT_ID),
            new PlayerScanTrophyProgressSynchronizerTestTrophyTitle($trophies),
            self::TITLE,
        );
    }

    private function createSynchronizer(PDO $database): PlayerScanTrophyProgressSynchronizer
    {
        return new PlayerScanTrophyProgressSynchronizer(
            new TrophyCalculator($database),
            new Psn100Logger($database),
            new PlayerEarnedTrophyPersister($database),
        );
    }
}

/**
 * Lets something else happen right before a statement, as if it came from another connection.
 */
final class PlayerScanTrophyProgressSynchronizerTestInterruptedPdo extends PDO
{
    private string $statement = '';

    private ?Closure $interruption = null;

    public function interruptBefore(string $statement, Closure $interruption): void
    {
        $this->statement = $statement;
        $this->interruption = $interruption;
    }

    /**
     * @param array<int, mixed> $options
     */
    #[\Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $interruption = $this->interruption;

        if ($interruption !== null && str_contains($query, $this->statement)) {
            $this->interruption = null;
            $interruption();
        }

        return parent::prepare($query, $options);
    }
}

final readonly class PlayerScanTrophyProgressSynchronizerTestUser
{
    public function __construct(private string $accountId)
    {
    }

    public function accountId(): string
    {
        return $this->accountId;
    }
}

final readonly class PlayerScanTrophyProgressSynchronizerTestTrophyTitle
{
    /**
     * @param list<UserTrophy> $trophies
     */
    public function __construct(private array $trophies)
    {
    }

    public function name(): string
    {
        return 'Example Game';
    }

    public function lastUpdatedDateTime(): string
    {
        return '2024-06-16T08:00:00Z';
    }

    /** @return list<UserTrophy> */
    public function trophies(): array
    {
        return $this->trophies;
    }
}
