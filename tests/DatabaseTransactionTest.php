<?php

declare(strict_types=1);

use PSN100\DatabaseTransaction;

require_once __DIR__ . '/MysqlTestCase.php';

final class DatabaseTransactionTest extends MysqlTestCase
{
    public function testEverythingIsSavedWhenTheWorkIsDone(): void
    {
        $result = DatabaseTransaction::run($this->database, function (): string {
            $this->log('First');
            $this->log('Second');

            return 'Done';
        });

        $this->assertSame('Done', $result);
        $this->assertFalse($this->database->inTransaction());
        $this->assertSame(['First', 'Second'], $this->fetchLog());
    }

    public function testNothingIsSavedWhenTheWorkFails(): void
    {
        try {
            DatabaseTransaction::run($this->database, function (): void {
                $this->log('First');

                throw new RuntimeException('Interrupted.');
            });
            $this->fail('Expected the error to reach the caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Interrupted.', $exception->getMessage());
        }

        $this->assertFalse($this->database->inTransaction());
        $this->assertSame([], $this->fetchLog());
    }

    public function testTheWorkStartsOverWhileOthersAreInTheWay(): void
    {
        $failures = [self::databaseError(1213), self::databaseError(1205)];
        $pauses = [];

        $result = DatabaseTransaction::runUntilDone(
            $this->database,
            function () use (&$failures): string {
                $this->log(count($failures) . ' failures left');

                if ($failures !== []) {
                    throw array_shift($failures);
                }

                return 'Done';
            },
            static function (int $seconds) use (&$pauses): void {
                $pauses[] = $seconds;
            }
        );

        $this->assertSame('Done', $result);
        $this->assertSame(['0 failures left'], $this->fetchLog());
        $this->assertSame([5, 5], $pauses);
    }

    public function testOtherErrorsEndTheWork(): void
    {
        foreach ([self::databaseError(1062), new RuntimeException('Interrupted.')] as $error) {
            try {
                DatabaseTransaction::runUntilDone(
                    $this->database,
                    static fn (): never => throw $error,
                    fn (int $seconds) => $this->fail('Expected no more attempts.')
                );
                $this->fail('Expected the error to reach the caller.');
            } catch (RuntimeException $exception) {
                $this->assertSame($error, $exception);
            }
        }
    }

    private function log(string $message): void
    {
        $this->database->prepare('INSERT INTO log (message) VALUES (?)')->execute([$message]);
    }

    /**
     * @return list<string>
     */
    private function fetchLog(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function databaseError(int $code): PDOException
    {
        $exception = new PDOException('Error ' . $code);
        $exception->errorInfo = ['HY000', $code, 'Error ' . $code];

        return $exception;
    }
}
