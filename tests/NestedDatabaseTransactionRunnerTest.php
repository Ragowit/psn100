<?php

declare(strict_types=1);

use PSN100\NestedDatabaseTransactionRunner;

require_once __DIR__ . '/TestCase.php';

final class NestedDatabaseTransactionRunnerTest extends TestCase
{
    public function testNestedExecuteTransactionCommitsDatabaseOnlyOnce(): void
    {
        $database = new TransactionDepthTrackingPDO();
        $runner = new NestedDatabaseTransactionRunner($database);

        $runner->execute(function () use ($runner): void {
            $runner->execute(static function (): void {
            });
        });

        $this->assertSame(1, $database->beginCount, 'Expected one database transaction to start.');
        $this->assertSame(1, $database->commitCount, 'Expected one database transaction to commit.');
        $this->assertSame(0, $database->rollBackCount, 'Expected no rollback for successful nested transactions.');
    }

    public function testNestedExecuteTransactionRollsBackDatabaseOnInnerFailure(): void
    {
        $database = new TransactionDepthTrackingPDO();
        $runner = new NestedDatabaseTransactionRunner($database);

        try {
            $runner->execute(function () use ($runner): void {
                $runner->execute(static function (): void {
                    throw new RuntimeException('Inner failure.');
                });
            });
            $this->fail('Expected inner transaction failure to bubble up.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Inner failure.', $exception->getMessage());
        }

        $this->assertSame(1, $database->beginCount, 'Expected one database transaction to start.');
        $this->assertSame(0, $database->commitCount, 'Expected failed nested transactions to avoid commit.');
        $this->assertSame(1, $database->rollBackCount, 'Expected failed nested transactions to roll back.');
    }

    public function testExecuteTransactionRollsBackWhenCommitFails(): void
    {
        $database = new TransactionDepthTrackingPDO(failOnCommit: true);
        $runner = new NestedDatabaseTransactionRunner($database);

        try {
            $runner->execute(static function (): void {
            });
            $this->fail('Expected commit failure to bubble up.');
        } catch (PDOException $exception) {
            $this->assertSame('Commit failed.', $exception->getMessage());
        }

        $this->assertSame(1, $database->beginCount, 'Expected one database transaction to start.');
        $this->assertSame(0, $database->commitCount, 'Expected failed commit to avoid counting as success.');
        $this->assertSame(1, $database->rollBackCount, 'Expected failed commit to roll back open transaction.');
        $this->assertFalse($database->inTransaction(), 'Expected rollback to clear transaction state.');
    }
}

final class TransactionDepthTrackingPDO extends PDO
{
    public int $beginCount = 0;
    public int $commitCount = 0;
    public int $rollBackCount = 0;
    private bool $inTransaction = false;

    public function __construct(private bool $failOnCommit = false)
    {
    }

    public function beginTransaction(): bool
    {
        $this->beginCount++;
        $this->inTransaction = true;

        return true;
    }

    public function commit(): bool
    {
        if ($this->failOnCommit) {
            throw new PDOException('Commit failed.');
        }

        $this->commitCount++;
        $this->inTransaction = false;

        return true;
    }

    public function rollBack(): bool
    {
        $this->rollBackCount++;
        $this->inTransaction = false;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function prepare(string $statement, array $options = []): PDOStatement
    {
        throw new RuntimeException('Unexpected SQL in transaction depth test: ' . $statement);
    }
}
