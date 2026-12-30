<?php

declare(strict_types=1);

use PSN100\Cron\ThirtyMinuteCronJob;
use PSN100\Cron\ThirtyMinuteCronJobApplication;

require_once __DIR__ . '/TestCase.php';

final class ThirtyMinuteCronJobWorkerValidationTest extends TestCase
{
    public function testRunThrowsRuntimeExceptionWhenWorkerDoesNotExist(): void
    {
        $database = new PDO('sqlite::memory:');
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('CREATE TABLE setting (id INTEGER PRIMARY KEY, refresh_token TEXT, npsso TEXT, scanning TEXT, scan_progress TEXT)');
        $database->exec('CREATE TABLE log (message TEXT NOT NULL)');

        try {
            new ThirtyMinuteCronJob($database, 999)->run();
            $this->fail('Expected RuntimeException for unknown worker id.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Worker 999 not found in setting table', $exception->getMessage());
        }

        $statement = $database->query('SELECT message FROM log');
        $message = $statement !== false ? $statement->fetchColumn() : false;
        $this->assertSame('Worker 999 not found in setting table', $message !== false ? (string) $message : '');
    }

    public function testApplicationRejectsNonPositiveWorkerIdBeforeBootstrapping(): void
    {
        $application = ThirtyMinuteCronJobApplication::fromGlobals(__DIR__ . '/../wwwroot', ['30th_minute.php', 'worker=0']);

        try {
            $application->run();
            $this->fail('Expected InvalidArgumentException for worker id 0.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('Worker ID must be greater than zero. Received: 0', $exception->getMessage());
        }
    }

    public function testRunCatchesTransientScanExceptionsInsteadOfTerminating(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');

        $this->assertStringContainsString('} catch (TypeError | Exception $exception) {', $source);
        $this->assertStringContainsString(
            'Transient PSN/network failures (e.g. cURL transfer errors)',
            $source
        );
        $this->assertStringContainsString(
            'Encountered a problem while scanning %s: %s. Waiting %s before retrying.',
            $source
        );
        $this->assertStringContainsString('$isQuickDbRetry = DatabaseLockConflict::matches($exception);', $source);
        $this->assertStringContainsString('$waitSeconds = $isQuickDbRetry ? 5 : 60', $source);
    }

    public function testAbortedScanKeepsTheWorkerLoopRunning(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');

        // The only way out of the loop is the code-change check; PSN hiccups pick the next player.
        $this->assertFalse(str_contains($source, 'break;'));
        $this->assertSame(1, preg_match(
            '/shouldAbortScan\(\)\) \{\s*(?:\/\/[^\n]*\s*)*continue;/',
            $source
        ));
    }

    public function testTitleLoopDoesNotRunInsideLongLivedDatabaseTransaction(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');

        $this->assertFalse(str_contains($source, '$this->database->beginTransaction()'));
        $this->assertFalse(str_contains($source, '$this->database->rollBack()'));
        $this->assertFalse(str_contains($source, '$this->database->commit()'));
        $this->assertStringContainsString(
            'Do not hold database locks while the title loop performs PSN',
            $source
        );
    }

    public function testVerificationWorkerAuthenticationIsDeferredUntilCatalogSynchronization(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');
        $selectionPosition = strpos($source, '$this->playerScanQueueSelector->selectNextCandidate');
        $verificationPosition = strpos($source, '$this->workerAuthenticator->authenticateWithDifferentWorker');

        $this->assertTrue($selectionPosition !== false);
        $this->assertTrue($verificationPosition !== false);
        $this->assertTrue($verificationPosition > $selectionPosition);
        $this->assertStringContainsString('fn (): PsnClient => $this->createClient(', $source);
    }
}
