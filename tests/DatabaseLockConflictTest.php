<?php

declare(strict_types=1);

use PSN100\DatabaseLockConflict;

require_once __DIR__ . '/MysqlTestCase.php';

final class DatabaseLockConflictTest extends MysqlTestCase
{
    public function testRecognizesALockWaitTimeout(): void
    {
        $this->database->exec("INSERT INTO player_queue (online_id, ip_address) VALUES ('Player', '')");
        $this->database->beginTransaction();
        $this->database->exec("UPDATE player_queue SET ip_address = '192.0.2.1'");
        $other = MysqlTestDatabase::openSecondConnection();
        $other->exec('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $other->exec("UPDATE player_queue SET ip_address = '192.0.2.2'");
            $this->fail('Expected the other transaction to be in the way.');
        } catch (PDOException $exception) {
            $this->assertTrue(DatabaseLockConflict::matches($exception));
            $this->assertTrue(DatabaseLockConflict::matches(
                new RuntimeException('Wrapped', previous: new LogicException('Twice', previous: $exception))
            ));
        } finally {
            $this->database->rollBack();
        }
    }

    public function testRecognizesADeadlock(): void
    {
        $deadlock = new PDOException('Deadlock found when trying to get lock');
        $deadlock->errorInfo = ['40001', 1213, 'Deadlock found when trying to get lock'];

        $this->assertTrue(DatabaseLockConflict::matches($deadlock));
    }

    public function testOtherErrorsAreNoLockConflicts(): void
    {
        try {
            $this->database->exec('SELECT * FROM no_such_table');
            $this->fail('Expected the table to be missing.');
        } catch (PDOException $exception) {
            $this->assertFalse(DatabaseLockConflict::matches($exception));
        }

        $this->assertFalse(DatabaseLockConflict::matches(new RuntimeException('1213')));
        $this->assertFalse(DatabaseLockConflict::matches(new PDOException('Without details', 1213)));
    }
}
