<?php

declare(strict_types=1);

use PSN100\TrophyMergeMappingService;

final class TrophyMergeServiceNameMergeTest extends TestCase
{
    public function testInsertMappingsByNameTrimsWhitespaceBeforeMatching(): void
    {
        $childTrophies = [
            [
                'np_communication_id' => 'NP_CHILD',
                'group_id' => 'default',
                'order_id' => 5,
                'name' => "\t trophy a \n",
            ],
        ];

        $parentTrophy = [
            'np_communication_id' => 'MERGE_000001',
            'group_id' => 'default',
            'order_id' => 7,
            'name' => "TrOpHy A\t\n",
        ];

        $database = new NameMappingPDO($childTrophies, $parentTrophy);
        $service = new TrophyMergeMappingService($database);

        $message = $service->insertMappingsByName(1, 2);

        $this->assertSame('', $message, 'Expected name-based merge to succeed without warnings.');

        $this->assertSame([
            [
                ':child_np_communication_id' => 'NP_CHILD',
                ':child_group_id' => 'default',
                ':child_order_id' => 5,
                ':parent_np_communication_id' => 'MERGE_000001',
                ':parent_group_id' => 'default',
                ':parent_order_id' => 7,
            ],
        ], $database->mappings, 'Expected whitespace differences to be ignored during name matching.');
    }
}

final class NameMappingPDO extends PDO
{
    /** @var list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> */
    private array $childTrophies;

    /** @var array{np_communication_id:string, group_id:string, order_id:int, name:string} */
    private array $parentTrophy;

    /** @var list<array<string, scalar>> */
    public array $mappings = [];

    /**
     * @param list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> $childTrophies
     * @param array{np_communication_id:string, group_id:string, order_id:int, name:string} $parentTrophy
     */
    public function __construct(array $childTrophies, array $parentTrophy)
    {
        $this->childTrophies = $childTrophies;
        $this->parentTrophy = $parentTrophy;
    }

    public function prepare(string $statement, array $options = []): PDOStatement
    {
        $normalized = preg_replace('/\s+/', ' ', trim($statement)) ?? '';

        if (
            str_contains($normalized, 'INNER JOIN child_title ct ON t.np_communication_id = ct.np_communication_id')
            && str_contains($normalized, ':child_game_id')
        ) {
            return new ChildTrophyStatement($this->childTrophies);
        }

        if (
            str_contains($normalized, 'INNER JOIN parent_title pt ON t.np_communication_id = pt.np_communication_id')
            && str_contains($normalized, ':parent_game_id')
        ) {
            return new ParentTrophyStatement([$this->parentTrophy]);
        }

        if (str_starts_with($normalized, 'INSERT IGNORE into trophy_merge')) {
            return new InsertMappingStatement($this);
        }

        throw new RuntimeException('Unexpected SQL statement: ' . $statement);
    }

    /** @param array<string, scalar> $mapping */
    public function recordMapping(array $mapping): void
    {
        $this->mappings[] = $mapping;
    }
}

final class ChildTrophyStatement extends PDOStatement
{
    /** @var list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> */
    private array $childTrophies;

    private int $index = 0;

    /** @param list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> $childTrophies */
    public function __construct(array $childTrophies)
    {
        $this->childTrophies = $childTrophies;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        // No-op for testing purposes.

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->index = 0;

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): array|false
    {
        if (!isset($this->childTrophies[$this->index])) {
            return false;
        }

        return $this->childTrophies[$this->index++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->childTrophies;
    }
}

final class ParentTrophyStatement extends PDOStatement
{
    /** @var list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> */
    private array $parentTrophies;

    private int $index = 0;

    /** @param list<array{np_communication_id:string, group_id:string, order_id:int, name:string}> $parentTrophies */
    public function __construct(array $parentTrophies)
    {
        $this->parentTrophies = $parentTrophies;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        // No-op for testing purposes.

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->index = 0;

        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): array|false
    {
        if (!isset($this->parentTrophies[$this->index])) {
            return false;
        }

        return $this->parentTrophies[$this->index++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return $this->parentTrophies;
    }
}

final class InsertMappingStatement extends PDOStatement
{
    private NameMappingPDO $database;

    /** @var array<string, scalar> */
    private array $parameters = [];

    public function __construct(NameMappingPDO $database)
    {
        $this->database = $database;
    }

    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        $this->parameters[(string) $param] = $value;

        return true;
    }

    public function execute(?array $params = null): bool
    {
        $this->database->recordMapping($this->parameters);

        return true;
    }
}
