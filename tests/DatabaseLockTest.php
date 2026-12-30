<?php

declare(strict_types=1);

use PSN100\DatabaseLock;

require_once __DIR__ . '/MysqlTestCase.php';

final class DatabaseLockTest extends MysqlTestCase
{
    private const string NAME = 'psn100_test';

    public function testTheLockIsHeldDuringTheWork(): void
    {
        $result = DatabaseLock::run($this->database, self::NAME, function (): string {
            $this->assertFalse($this->isFree());

            return 'Done';
        });

        $this->assertSame('Done', $result);
        $this->assertTrue($this->isFree());
    }

    public function testTheLockIsGivenBackWhenTheWorkFails(): void
    {
        try {
            DatabaseLock::run($this->database, self::NAME, static function (): never {
                throw new RuntimeException('Interrupted.');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted.', $exception->getMessage());
        }

        $this->assertTrue($this->isFree());
    }

    private function isFree(): bool
    {
        $query = MysqlTestDatabase::openSecondConnection()->prepare('SELECT IS_FREE_LOCK(?)');
        $query->execute([self::NAME]);

        return $query->fetchColumn() === 1;
    }
}
