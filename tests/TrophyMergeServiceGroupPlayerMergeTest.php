<?php

declare(strict_types=1);

use PSN100\TrophyMergePlayerProgressUpdater;

final class TrophyMergeServiceGroupPlayerMergeTest extends TestCase
{
    public function testUpdateTrophyGroupPlayerOnlyRecalculatesMergedChildPlayers(): void
    {
        $pdo = new RecordingGroupPlayerPDO(
            'NP_CHILD_2',
            'MERGE_000010',
            ['NP_CHILD_1', 'NP_CHILD_2'],
            [['parent_group_id' => 'default']],
            ['101', '102']
        );
        $updater = new TrophyMergePlayerProgressUpdater($pdo);

        $updater->updateTrophyGroupPlayer(42);

        $this->assertSame(
            'MERGE_000010',
            $pdo->groupQueryParameters[':parent_np_communication_id'] ?? null,
            'Expected group query to use the merge parent id.'
        );
        $this->assertSame(
            ['NP_CHILD_2'],
            $pdo->zeroProgressChildIds,
            'Expected zero-progress insert to only use the merged child.'
        );
        $this->assertSame(101, $pdo->zeroProgressParameters[':account_from'] ?? null);
        $this->assertSame(102, $pdo->zeroProgressParameters[':account_to'] ?? null);
        $this->assertSame(
            'MERGE_000010',
            $pdo->zeroProgressParameters[':np_communication_id'] ?? null,
            'Expected zero-progress insert to target the merge title.'
        );
        $this->assertTrue(
            str_contains($pdo->zeroProgressSql ?? '', 'IN (:child_np_0)'),
            'Expected zero-progress insert to use the merged child placeholder.'
        );
        $this->assertTrue(
            str_contains($pdo->groupPlayerMergeSql ?? '', 'tg.max_score = 0'),
            'Expected merge progress SQL to branch when a group has no obtainable points.'
        );
        $this->assertTrue(
            str_contains($pdo->groupPlayerMergeSql ?? '', '100,'),
            'Expected merge progress SQL to set 100% when a group has no obtainable points.'
        );
        $this->assertTrue(
            str_contains($pdo->groupPlayerMergeSql ?? '', 'accounts AS')
                && str_contains($pdo->groupPlayerMergeSql ?? '', 'trophy_title_player')
                && str_contains($pdo->groupPlayerMergeSql ?? '', 'te.account_id = a.account_id'),
            'Expected merge progress SQL to drive trophy_earned by account_id for partition pruning.'
        );
        $this->assertTrue(
            str_contains(
                $pdo->groupPlayerMergeSql ?? '',
                'IN (:child_np_0) AND account_id BETWEEN :account_from AND :account_to'
            ),
            'Expected merge progress SQL to scope accounts to a batch of the merged child players.'
        );
    }
}

final class RecordingGroupPlayerPDO extends PDO
{
    /** @var list<string> */
    public array $zeroProgressChildIds = [];
    /** @var array<string, scalar|null> */
    public array $groupQueryParameters = [];
    /** @var array<string, scalar|null> */
    public array $zeroProgressParameters = [];
    public ?string $zeroProgressSql = null;
    public ?string $groupPlayerMergeSql = null;

    public function __construct(
        private string $childNpCommunicationId,
        private string $parentNpCommunicationId,
        private array $childNpCommunicationIds,
        private array $groupRows,
        private array $childAccountIds = []
    ) {
    }

    public function prepare(string $statement, array $options = []): PDOStatement
    {
        $trimmed = trim((string) $statement);
        $normalized = preg_replace('/\s+/', ' ', $trimmed) ?? '';

        if (str_starts_with($normalized, 'SELECT np_communication_id FROM trophy_title')) {
            return new RecordingScalarStatement($this->childNpCommunicationId);
        }

        if (str_starts_with($normalized, 'SELECT DISTINCT parent_np_communication_id FROM trophy_merge')) {
            return new RecordingAssocStatement(['parent_np_communication_id' => $this->parentNpCommunicationId]);
        }

        if (str_starts_with($normalized, 'SELECT DISTINCT child_np_communication_id FROM trophy_merge')) {
            return new RecordingColumnStatement($this->childNpCommunicationIds);
        }

        if (str_starts_with($normalized, 'SELECT account_id FROM trophy_title_player')) {
            return new RecordingColumnStatement($this->childAccountIds);
        }

        if (str_starts_with($normalized, 'SELECT DISTINCT parent_group_id FROM trophy_merge')) {
            return new RecordingGroupStatement($this, $this->groupRows);
        }

        if (str_starts_with($normalized, 'INSERT INTO trophy_group_player')) {
            $this->groupPlayerMergeSql = $trimmed;

            return new RecordingExecuteStatement();
        }

        if (str_starts_with($normalized, 'INSERT IGNORE INTO trophy_group_player')) {
            $this->zeroProgressSql = $trimmed;

            return new RecordingZeroProgressStatement($this);
        }

        throw new RuntimeException('Unexpected SQL statement: ' . $trimmed);
    }

    public function recordZeroProgress(array $parameters): void
    {
        $this->zeroProgressParameters = $parameters;
        $this->zeroProgressChildIds = array_values(array_filter(
            $parameters,
            static fn ($value, $key): bool => str_starts_with((string) $key, ':child_np_'),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    public function recordGroupQueryParameters(array $parameters): void
    {
        $this->groupQueryParameters = $parameters;
    }
}

final class RecordingScalarStatement extends PDOStatement
{
    public function __construct(private string $value)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchColumn(int $column = 0): string
    {
        return $this->value;
    }
}

final class RecordingAssocStatement extends PDOStatement
{
    public function __construct(private array $row)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): array|false
    {
        $row = $this->row;
        $this->row = [];

        return $row === [] ? false : $row;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $row = $this->row;
        $this->row = [];

        if ($row === []) {
            return [];
        }

        if ($mode === PDO::FETCH_COLUMN) {
            return array_values($row);
        }

        return [$row];
    }
}

final class RecordingColumnStatement extends PDOStatement
{
    /** @var list<string> */
    private array $rows;

    /** @param list<string> $rows */
    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->rows;
    }
}

final class RecordingGroupStatement extends PDOStatement
{
    /** @var list<array{parent_group_id:string}> */
    private array $rows;
    /** @var array<string, scalar|null> */
    private array $parameters = [];

    /** @param list<array{parent_group_id:string}> $rows */
    public function __construct(private RecordingGroupPlayerPDO $pdo, array $rows)
    {
        $this->rows = $rows;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[(string) $param] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->recordGroupQueryParameters($this->parameters);

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): array|false
    {
        if ($this->rows === []) {
            return false;
        }

        return array_shift($this->rows);
    }
}

final class RecordingExecuteStatement extends PDOStatement
{
    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        return true;
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }
}

final class RecordingZeroProgressStatement extends PDOStatement
{
    /** @var array<string, scalar|null> */
    private array $parameters = [];

    public function __construct(private RecordingGroupPlayerPDO $pdo)
    {
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[(string) $param] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->pdo->recordZeroProgress($this->parameters);

        return true;
    }
}
