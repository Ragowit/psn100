<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatCheckRunner;
use PSN100\Psn100Logger;

require_once __DIR__ . '/CheatTestCase.php';

final class CheatCheckRunnerTest extends CheatTestCase
{
    private Psn100Logger $logger;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = new Psn100Logger($this->database);
    }

    public function testRetriesDeadlocksWithBackoffUntilTheCheckSucceeds(): void
    {
        $attempts = 0;
        $sleeps = [];
        $runner = new CheatCheckRunner(
            function (int $accountId) use (&$attempts): void {
                $attempts++;
                if ($attempts <= 3) {
                    throw $this->pdoException($attempts === 2 ? 1205 : 1213);
                }
            },
            $this->logger,
            static function (int $seconds) use (&$sleeps): void {
                $sleeps[] = $seconds;
            }
        );

        $runner->run(1, 'Player');

        $this->assertSame(4, $attempts);
        $this->assertSame([1, 2, 4], $sleeps);
        $this->assertStringContainsString('transient error, retrying in 1 s', $this->fetchLog());
    }

    public function testLogsOtherErrorsAndLetsTheScanContinue(): void
    {
        $attempts = 0;
        $runner = new CheatCheckRunner(
            function (int $accountId) use (&$attempts): void {
                $attempts++;
                throw $this->pdoException(1146, "Table 'psn100.player_cheat_finding' doesn't exist");
            },
            $this->logger,
            static function (int $seconds): void {
                throw new LogicException('Must not sleep for a non-transient error.');
            }
        );

        $runner->run(7, 'Player');

        $this->assertSame(1, $attempts);
        $this->assertStringContainsString("Cheat detection failed for Player (7): Table 'psn100.player_cheat_finding' doesn't exist", $this->fetchLog());
    }

    private function pdoException(int $code, string $message = 'Deadlock found'): PDOException
    {
        $exception = new PDOException($message);
        $exception->errorInfo = ['HY000', $code, $message];

        return $exception;
    }
}
