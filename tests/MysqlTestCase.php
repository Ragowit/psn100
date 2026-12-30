<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/TestCase.php';

/**
 * Tests against MySQL with the real schema. They are left out unless the integration tests are enabled,
 * see MysqlTestDatabase. Every test starts with an empty database.
 */
abstract class MysqlTestCase extends TestCase
{
    protected PDO $database;

    #[\Override]
    final protected function canRun(): bool
    {
        return MysqlTestDatabase::isEnabled();
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->database = MysqlTestDatabase::connectToEmptyDatabase();
    }
}
