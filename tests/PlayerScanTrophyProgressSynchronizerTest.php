<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanTrophyProgressSynchronizer;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnNotFoundException;
use PSN100\PlayStation\PsnPayload;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;
use PSN100\TrophyMergeMethod;
use PSN100\TrophyMergeService;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

final class PlayerScanTrophyProgressSynchronizerTest extends MysqlTestCase
{
    private const string TITLE = 'NPWR12345_00';
    private const string MERGED_TITLE = 'MERGE_000001';
    private const string LARGE_ACCOUNT_ID = '9223372036854775808';

    private const array EARNED_TROPHY = [
        'trophyId' => 0,
        'earned' => true,
        'earnedDateTime' => '2024-06-15T10:30:00Z',
    ];

    private MysqlTrophyFixture $fixture;

    /** @var list<int> */
    private array $waits = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->waits = [];
    }

    public function testSavesEarnedAndStartedTrophiesAndThenTheTotals(): void
    {
        // Trophy 2 is in the catalog but not in the player's version of the title, and the other way round for 9.
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze'], '001' => ['bronze', 'bronze', 'bronze']]);

        $this->synchronize($this->database, self::answer([
            self::EARNED_TROPHY,
            ['trophyId' => 1, 'earned' => false, 'progress' => '5'],
            ['trophyId' => 3, 'earned' => false, 'progress' => '0'],
            ['trophyId' => 9, 'earned' => false],
        ]));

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
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'bronze']]);
        $this->fixture->addTitle(self::MERGED_TITLE, ['default' => ['bronze', 'bronze']]);
        $this->fixture->addMerge(self::TITLE, self::MERGED_TITLE);
        $this->fixture->earn(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID, [1 => '2023-01-01 00:00:00']);

        $this->synchronize($this->database, self::answer([self::EARNED_TROPHY]));

        $this->assertSame(
            [2, 0, 0, 0, 100, '2024-06-16 08:00:00', '2023-01-01 00:00:00', '2024-06-15 10:30:00'],
            $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID)
        );
    }

    public function testMergeDuringTheScanGivesThePlayerTheMergedTitleAsWell(): void
    {
        foreach (['INSERT INTO trophy_earned', 'INSERT INTO trophy_title_player'] as $statement) {
            $this->setUp();
            $this->fixture->addTitle(self::TITLE, ['default' => ['bronze', 'bronze']]);
            $this->fixture->addTitle(self::MERGED_TITLE, ['default' => ['bronze', 'bronze']]);
            $merge = new TrophyMergeService($this->database);
            $scan = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
            $scan->interruptBefore($statement, fn (): string => $merge->mergeGames(
                $this->fixture->fetchValue('SELECT MIN(id) FROM trophy_title'),
                $this->fixture->fetchValue('SELECT MAX(id) FROM trophy_title'),
                TrophyMergeMethod::Order
            ));

            $this->synchronize($scan, self::answer([self::EARNED_TROPHY]));

            $this->assertSame(
                [1, 0, 0, 0, 50, '2024-06-16 08:00:00', '2024-06-15 10:30:00', '2024-06-15 10:30:00'],
                $this->fixture->fetchTitlePlayer(self::MERGED_TITLE, self::LARGE_ACCOUNT_ID),
                "A merge right before {$statement}."
            );
        }
    }

    public function testATitleThatIsNotFoundIsAskedForAgain(): void
    {
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze']]);
        $notFound = new PsnHttpResponse(404, [], '{}');

        $this->synchronize($this->database, $notFound, $notFound, self::answer([self::EARNED_TROPHY]));

        $this->assertSame([2, 4], $this->waits);
        $this->assertCount(1, $this->fixture->fetchTrophies(self::TITLE, self::LARGE_ACCOUNT_ID));
        $this->assertSame([], $this->log());
    }

    public function testATitleThatIsNeverFoundIsLoggedAndLeftToTheScan(): void
    {
        $this->fixture->addTitle(self::TITLE, ['default' => ['bronze']]);

        try {
            $this->synchronize($this->database, ...array_fill(0, 5, new PsnHttpResponse(404, [], '{}')));
        } catch (PsnNotFoundException) {
            $this->assertSame([2, 4, 8, 16], $this->waits);
            $this->assertSame(null, $this->fixture->fetchTitlePlayer(self::TITLE, self::LARGE_ACCOUNT_ID));
            $this->assertCount(1, $this->log());
            $this->assertStringContainsString(
                'Fetching trophies for Example Game (NPWR12345_00) failed with PlayStation API answered HTTP 404',
                $this->log()[0]
            );
            $this->assertStringContainsString(' after 5 attempts.', $this->log()[0]);

            return;
        }

        $this->fail('Expected the last answer to be reported.');
    }

    /**
     * @param list<array<string, int|bool|string>> $trophies the player's progress on each trophy
     */
    private static function answer(array $trophies): PsnHttpResponse
    {
        return FakePsnHttpTransport::json(['trophies' => $trophies]);
    }

    private function synchronize(PDO $database, PsnHttpResponse ...$answers): void
    {
        $title = UserTrophyTitle::fromPayload(
            new PsnClient('token', new FakePsnHttpTransport(array_values($answers))),
            self::LARGE_ACCOUNT_ID,
            new PsnPayload([
                'npCommunicationId' => self::TITLE,
                'npServiceName' => 'trophy',
                'trophyTitleName' => 'Example Game',
            ])
        );

        $synchronizer = new PlayerScanTrophyProgressSynchronizer(
            $database,
            new Psn100Logger($database),
            function (int $seconds): void {
                $this->waits[] = $seconds;
            }
        );
        $synchronizer->saveTrophies(
            self::TITLE,
            self::LARGE_ACCOUNT_ID,
            $synchronizer->fetchTrophies($title),
            '2024-06-16 08:00:00'
        );
    }

    /**
     * @return list<string>
     */
    private function log(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }
}
