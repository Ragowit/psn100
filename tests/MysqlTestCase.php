<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestDatabase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/TestCase.php';

/**
 * Tests that use the database. Each of them starts with empty tables. They are left out when there is no MySQL to
 * run them with, see MysqlTestDatabase.
 */
abstract class MysqlTestCase extends TestCase
{
    protected PDO $database;

    protected MysqlTrophyFixture $fixture;

    #[\Override]
    final public function canRun(): bool
    {
        return MysqlTestDatabase::isEnabled();
    }

    #[\Override]
    protected function setUp(): void
    {
        $this->database = MysqlTestDatabase::connectToEmptyDatabase();
        $this->fixture = new MysqlTrophyFixture($this->database);
    }
}
