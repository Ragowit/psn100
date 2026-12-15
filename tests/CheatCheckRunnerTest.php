<?php

declare(strict_types=1);

use PSN100\CheatDetection\CheatCheckRunner;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/CheatDetectionTestDatabase.php';
require_once __DIR__ . '/../wwwroot/classes/Psn100Logger.php';

final class CheatCheckRunnerTest extends TestCase
{
    private PDO $database;
    private Psn100Logger $logger;

    protected function setUp(): void
    {
        $this->database = CheatDetectionTestDatabase::create();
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
        $this->assertStringContainsString('transient error, retrying in 1 s', $this->logMessages());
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
        $this->assertStringContainsString("Cheat detection failed for Player (7): Table 'psn100.player_cheat_finding' doesn't exist", $this->logMessages());
    }

    public function testScanJobRunsTheCheatCheckBeforeFinalizingTheScan(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');

        $check = strpos($source, '$this->checkPlayerForCheating(');
        $finalize = strpos($source, '$this->scanCompletionService->finalizeSuccessfulScan(');

        $this->assertTrue($check !== false && $finalize !== false && $check < $finalize);
    }

    private function pdoException(int $code, string $message = 'Deadlock found'): PDOException
    {
        $exception = new PDOException($message);
        $exception->errorInfo = ['HY000', $code, $message];

        return $exception;
    }

    private function logMessages(): string
    {
        return implode("\n", $this->database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN));
    }
}
