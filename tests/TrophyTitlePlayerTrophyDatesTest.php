<?php

declare(strict_types=1);

use PSN100\PlayerTimelineService;
use PSN100\TrophyCalculator;
use PSN100\TrophyMergeAccountRange;
use PSN100\TrophyMergePlayerProgressRecalculator;

final class TrophyTitlePlayerTrophyDatesTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('CREATE TABLE trophy_title (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, name TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy_title_meta (np_communication_id TEXT PRIMARY KEY, status INTEGER NOT NULL DEFAULT 0)');
        $this->pdo->exec('CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT NOT NULL, group_id TEXT NOT NULL, order_id INTEGER NOT NULL)');
        $this->pdo->exec('CREATE TABLE trophy_earned (trophy_id INTEGER NOT NULL, account_id INTEGER NOT NULL, earned_date TEXT NULL, progress INTEGER NULL, earned INTEGER NOT NULL DEFAULT 1, PRIMARY KEY (trophy_id, account_id))');
        $this->pdo->exec('CREATE TABLE trophy_title_player (np_communication_id TEXT NOT NULL, account_id INTEGER NOT NULL, bronze INTEGER NOT NULL DEFAULT 0, silver INTEGER NOT NULL DEFAULT 0, gold INTEGER NOT NULL DEFAULT 0, platinum INTEGER NOT NULL DEFAULT 0, progress INTEGER NOT NULL DEFAULT 0, last_updated_date TEXT NOT NULL, first_trophy_date TEXT NULL, last_trophy_date TEXT NULL, PRIMARY KEY (np_communication_id, account_id))');
    }

    public function testTimelineUsesStoredTrophyDates(): void
    {
        $this->insertTitle(1, 'NPWR00001_00', 'Dated', 0);
        $this->insertTitle(2, 'NPWR00002_00', 'No timestamps', 0);
        $this->insertTitle(3, 'NPWR00003_00', 'Nothing earned', 0);
        $this->insertTitle(4, 'NPWR00004_00', 'Merged child', 2);
        $this->insertTitlePlayer('NPWR00001_00', 7, 3, '2024-05-01 10:00:00', '2024-01-10 12:00:00', '2024-03-02 08:00:00');
        $this->insertTitlePlayer('NPWR00002_00', 7, 1, '2023-12-24 18:00:00', null, null);
        $this->insertTitlePlayer('NPWR00003_00', 7, 0, '2024-06-01 00:00:00', null, null);
        $this->insertTitlePlayer('NPWR00004_00', 7, 5, '2024-06-01 00:00:00', '2022-01-01 00:00:00', '2022-01-02 00:00:00');

        $timeline = (new PlayerTimelineService($this->pdo))->getTimelineData(7);

        $this->assertTrue($timeline !== null);
        $entries = $timeline->getEntries();
        $this->assertCount(2, $entries);
        $this->assertSame('No timestamps', $entries[0]->getName());
        $this->assertSame('2023-12-24', $entries[0]->getFirstTrophyDate()->format('Y-m-d'));
        $this->assertSame('2023-12-24', $entries[0]->getLastTrophyDate()->format('Y-m-d'));
        $this->assertSame('Dated', $entries[1]->getName());
        $this->assertSame('2024-01-10', $entries[1]->getFirstTrophyDate()->format('Y-m-d'));
        $this->assertSame('2024-03-02', $entries[1]->getLastTrophyDate()->format('Y-m-d'));
        $this->assertSame('2023-12-01', $timeline->getStartDate()->format('Y-m-d'));
        $this->assertSame('2024-04-01', $timeline->getEndDate()->format('Y-m-d'));
    }

    public function testMergeRecalculationStoresParentTrophyDatesForChildPlayersInRange(): void
    {
        $this->pdo->exec("INSERT INTO trophy (id, np_communication_id, group_id, order_id) VALUES
            (1, 'MERGE_000001', 'default', 0), (2, 'MERGE_000001', 'default', 1), (3, 'NP_CHILD', 'default', 0)");
        $this->insertTitlePlayer('NP_CHILD', 5, 1, '2024-01-01 00:00:00', null, null);
        $this->insertTitlePlayer('NP_CHILD', 9, 1, '2024-01-01 00:00:00', null, null);
        $this->insertTitlePlayer('MERGE_000001', 5, 1, '2024-01-01 00:00:00', null, null);
        $this->insertTitlePlayer('MERGE_000001', 9, 1, '2024-01-01 00:00:00', null, null);
        $this->pdo->exec("INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned) VALUES
            (1, 5, '2021-02-03 04:05:06', 1), (2, 5, '2021-08-01 00:00:00', 1), (2, 9, '2020-01-01 00:00:00', 1),
            (3, 5, '1999-01-01 00:00:00', 1), (1, 9, '2019-01-01 00:00:00', 0)");

        $refresh = new ReflectionMethod(TrophyMergePlayerProgressRecalculator::class, 'refreshTrophyDates');
        $refresh->invoke(
            new TrophyMergePlayerProgressRecalculator($this->pdo),
            'MERGE_000001',
            ':child_np_0',
            ['NP_CHILD'],
            new TrophyMergeAccountRange(1, 6)
        );

        $rows = $this->pdo->query("SELECT account_id, first_trophy_date, last_trophy_date FROM trophy_title_player
            WHERE np_communication_id = 'MERGE_000001' ORDER BY account_id")->fetchAll(PDO::FETCH_ASSOC);
        $this->assertSame('2021-02-03 04:05:06', $rows[0]['first_trophy_date']);
        $this->assertSame('2021-08-01 00:00:00', $rows[0]['last_trophy_date']);
        $this->assertSame(null, $rows[1]['first_trophy_date'], 'Account 9 is outside the batch range.');
    }

    public function testRecalculateTrophyTitleStoresFirstAndLastEarnedDate(): void
    {
        $database = new TrophyDatesRecordingPDO(['first_trophy_date' => '2020-01-02 03:04:05', 'last_trophy_date' => null]);

        (new TrophyCalculator($database))->recalculateTrophyTitle('NPWR00001_00', '2024-05-01T10:00:00Z', false, '7', false);

        $this->assertSame('2020-01-02 03:04:05', $database->upsertValues[':first_trophy_date'] ?? 'missing');
        $this->assertSame([null, PDO::PARAM_NULL], $database->upsertNullTypes[':last_trophy_date'] ?? 'missing');
        $this->assertStringContainsString('first_trophy_date = new.first_trophy_date', $database->upsertSql);
        $this->assertStringContainsString('last_trophy_date = new.last_trophy_date', $database->upsertSql);
    }

    private function insertTitle(int $id, string $npCommunicationId, string $name, int $status): void
    {
        $statement = $this->pdo->prepare('INSERT INTO trophy_title (id, np_communication_id, name) VALUES (?, ?, ?)');
        $statement->execute([$id, $npCommunicationId, $name]);
        $statement = $this->pdo->prepare('INSERT INTO trophy_title_meta (np_communication_id, status) VALUES (?, ?)');
        $statement->execute([$npCommunicationId, $status]);
    }

    private function insertTitlePlayer(
        string $npCommunicationId,
        int $accountId,
        int $bronze,
        string $lastUpdatedDate,
        ?string $firstTrophyDate,
        ?string $lastTrophyDate,
    ): void {
        $statement = $this->pdo->prepare('INSERT INTO trophy_title_player
            (np_communication_id, account_id, bronze, progress, last_updated_date, first_trophy_date, last_trophy_date)
            VALUES (?, ?, ?, 0, ?, ?, ?)');
        $statement->execute([$npCommunicationId, $accountId, $bronze, $lastUpdatedDate, $firstTrophyDate, $lastTrophyDate]);
    }
}

final class TrophyDatesRecordingPDO extends PDO
{
    /** @var array<string, mixed> */
    public array $upsertValues = [];

    /** @var array<string, array{0: mixed, 1: int}> */
    public array $upsertNullTypes = [];

    public string $upsertSql = '';

    /** @param array{first_trophy_date: ?string, last_trophy_date: ?string} $dates */
    public function __construct(private array $dates)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement
    {
        $normalized = preg_replace('/\s+/', ' ', trim($query)) ?? '';

        if (str_starts_with($normalized, 'SELECT MIN(te.earned_date)')) {
            return new TrophyDatesRecordingStatement($this, $this->dates, false);
        }

        if (str_starts_with($normalized, 'INSERT INTO trophy_title_player')) {
            $this->upsertSql = $normalized;

            return new TrophyDatesRecordingStatement($this, false, true);
        }

        return new TrophyDatesRecordingStatement($this, ['bronze' => 1, 'silver' => 0, 'gold' => 0, 'platinum' => 0], false);
    }
}

final class TrophyDatesRecordingStatement extends PDOStatement
{
    public function __construct(
        private TrophyDatesRecordingPDO $database,
        private array|false $row,
        private bool $records,
    ) {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        if ($this->records) {
            $this->database->upsertValues[(string) $param] = $value;
            $this->database->upsertNullTypes[(string) $param] = [$value, $type];
        }

        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row;
    }
}
