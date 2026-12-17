<?php

declare(strict_types=1);

use PSN100\Cron\PlayerEarnedTrophyPersister;

require_once __DIR__ . '/TestCase.php';

final class PlayerEarnedTrophyPersisterTest extends TestCase
{
    public function testPersistEarnedTrophyUpsertsChildWithoutMergeParent(): void
    {
        $pdo = new PlayerEarnedTrophyPersisterRecordingPDO(['trophy_id' => 501, 'parent_trophy_id' => null]);
        $persister = new PlayerEarnedTrophyPersister($pdo);

        $persister->persistEarnedTrophy(
            'NPWR12345_00',
            'default',
            3,
            '42',
            true,
            '',
            '2024-06-15T10:30:00Z',
        );

        $this->assertSame(1, $pdo->upsertExecutions, 'Expected a single child trophy upsert.');
        $this->assertSame(1, $pdo->lookupExecutions, 'Expected one trophy id lookup.');
        $this->assertSame([
            ':np_communication_id' => 'NPWR12345_00',
            ':group_id' => 'default',
            ':order_id' => 3,
        ], $pdo->lookupParameters, 'Unexpected trophy lookup parameters.');

        $this->assertTrue(
            str_contains($pdo->upsertSql[0], 'IF(trophy_earned.earned = 0, new.earned_date, trophy_earned.earned_date)'),
            'Child upsert should use child-specific earned_date merge rule.'
        );
        $this->assertTrue(
            str_contains($pdo->upsertSql[0], 'IF(trophy_earned.earned = 1, trophy_earned.earned, new.earned)'),
            'Child upsert must never allow earned to go from 1 to 0.'
        );
        $this->assertFalse(
            str_contains($pdo->upsertSql[0], 'earned = new.earned'),
            'Child upsert must not overwrite earned unconditionally.'
        );

        $this->assertSame([
            ':trophy_id' => 501,
            ':account_id' => '42',
            ':earned_date' => '2024-06-15 10:30:00',
            ':progress' => null,
            ':earned' => 1,
        ], $pdo->upsertParameters[0], 'Unexpected child upsert parameters.');
    }

    public function testPersistEarnedTrophyPropagatesToMergeParent(): void
    {
        $pdo = new PlayerEarnedTrophyPersisterRecordingPDO(['trophy_id' => 501, 'parent_trophy_id' => '9001']);
        $persister = new PlayerEarnedTrophyPersister($pdo);

        $persister->persistEarnedTrophy(
            'NPWR12345_00',
            'default',
            3,
            '42',
            false,
            '55',
            '',
        );

        $this->assertSame(2, $pdo->upsertExecutions, 'Expected child and parent trophy upserts.');
        $this->assertSame(1, $pdo->lookupExecutions, 'Child and parent ids should come from one lookup.');
        $this->assertTrue(
            str_contains($pdo->upsertSql[1], 'IF(trophy_earned.earned = 1, trophy_earned.earned, new.earned)'),
            'Parent upsert should use parent-specific earned merge rule.'
        );
        $this->assertTrue(
            str_contains($pdo->upsertSql[1], 'trophy_earned.earned_date < new.earned_date'),
            'Parent upsert should keep the earliest earned date.'
        );

        $this->assertSame([
            ':trophy_id' => 9001,
            ':account_id' => '42',
            ':earned_date' => null,
            ':progress' => 55,
            ':earned' => 0,
        ], $pdo->upsertParameters[1], 'Unexpected parent upsert parameters.');
    }

    public function testPersistEarnedTrophyPreservesAccountIdsAbovePhpIntMax(): void
    {
        $pdo = new PlayerEarnedTrophyPersisterRecordingPDO(['trophy_id' => 1, 'parent_trophy_id' => null]);
        $persister = new PlayerEarnedTrophyPersister($pdo);
        $largeAccountId = '9223372036854775808';

        $persister->persistEarnedTrophy(
            'NPWR12345_00',
            'default',
            1,
            $largeAccountId,
            true,
            '',
            '2024-06-15T10:30:00Z',
        );

        $this->assertSame($largeAccountId, $pdo->upsertParameters[0][':account_id']);
    }

    public function testPersistEarnedTrophyThrowsWhenTrophyIsMissing(): void
    {
        $pdo = new PlayerEarnedTrophyPersisterRecordingPDO(null);
        $persister = new PlayerEarnedTrophyPersister($pdo);

        try {
            $persister->persistEarnedTrophy('NPWR12345_00', 'default', 9, '42', true, '', '');
            $this->fail('Expected a missing trophy to throw.');
        } catch (RuntimeException $exception) {
            $this->assertTrue(str_contains($exception->getMessage(), 'NPWR12345_00/default/9'));
        }

        $this->assertSame(0, $pdo->upsertExecutions, 'Nothing should be written for a missing trophy.');
    }

    public function testPersistEarnedTrophyWritesToSqliteSchema(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE trophy (id INTEGER PRIMARY KEY, np_communication_id TEXT, group_id TEXT, order_id INTEGER)');
        $pdo->exec(
            'CREATE TABLE trophy_merge (child_np_communication_id TEXT, child_group_id TEXT, child_order_id INTEGER, '
            . 'parent_np_communication_id TEXT, parent_group_id TEXT, parent_order_id INTEGER)'
        );
        $pdo->exec("INSERT INTO trophy VALUES (7, 'NPWR1_00', 'default', 0), (8, 'MERGE_000001', 'default', 4)");
        $pdo->exec("INSERT INTO trophy_merge VALUES ('NPWR1_00', 'default', 0, 'MERGE_000001', 'default', 4)");

        $lookup = (new ReflectionMethod(PlayerEarnedTrophyPersister::class, 'findTrophyIds'))
            ->invoke(new PlayerEarnedTrophyPersister($pdo), 'NPWR1_00', 'default', 0);

        $this->assertSame(['trophy_id' => 7, 'parent_trophy_id' => 8], $lookup);
    }
}

/**
 * @phpstan-type TrophyIdRow array{trophy_id: int|string, parent_trophy_id: int|string|null}
 */
final class PlayerEarnedTrophyPersisterRecordingPDO extends PDO
{
    /** @var list<string> */
    public array $upsertSql = [];

    /** @var list<array<string, scalar|null>> */
    public array $upsertParameters = [];

    public int $upsertExecutions = 0;

    public int $lookupExecutions = 0;

    /** @var array<string, scalar|null> */
    public array $lookupParameters = [];

    /**
     * @param TrophyIdRow|null $trophyIds
     */
    public function __construct(private readonly ?array $trophyIds)
    {
    }

    public function prepare(string $statement, array $options = []): PDOStatement
    {
        $trimmed = trim($statement);

        if (str_contains($trimmed, 'INSERT INTO trophy_earned')) {
            return new PlayerEarnedTrophyPersisterRecordingStatement($this, $trimmed, null);
        }

        if (str_contains($trimmed, 'FROM trophy t')) {
            return new PlayerEarnedTrophyPersisterRecordingStatement($this, $trimmed, $this->trophyIds);
        }

        throw new RuntimeException('Unexpected SQL statement: ' . $trimmed);
    }

    /** @param array<string, scalar|null> $parameters */
    public function record(string $sql, array $parameters): void
    {
        if (str_contains($sql, 'INSERT INTO trophy_earned')) {
            $this->upsertSql[] = $sql;
            $this->upsertParameters[] = $parameters;
            $this->upsertExecutions++;

            return;
        }

        $this->lookupParameters = $parameters;
        $this->lookupExecutions++;
    }
}

final class PlayerEarnedTrophyPersisterRecordingStatement extends PDOStatement
{
    /** @var array<string, scalar|null> */
    private array $parameters = [];

    /**
     * @param array<string, mixed>|null $row
     */
    public function __construct(
        private readonly PlayerEarnedTrophyPersisterRecordingPDO $pdo,
        private readonly string $sql,
        private readonly ?array $row,
    ) {
    }

    public function bindValue(int|string $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[(string) $param] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->record($this->sql, $this->parameters);

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->row ?? false;
    }
}
