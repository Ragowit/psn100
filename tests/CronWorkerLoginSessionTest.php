<?php

declare(strict_types=1);

use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Cron\CronWorkerLoginSession;
use PSN100\Cron\WorkerScanCoordinator;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnLogin;
use PSN100\Psn100Logger;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class CronWorkerLoginSessionTest extends TestCase
{
    private PDO $database;
    private Psn100Logger $logger;
    private WorkerScanCoordinator $workerScanCoordinator;
    /** @var list<int> */
    private array $sleptSeconds = [];

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE setting (id INTEGER PRIMARY KEY, refresh_token TEXT, npsso TEXT, scanning TEXT, scan_progress TEXT)'
        );
        $this->database->exec('CREATE TABLE log (message TEXT NOT NULL)');
        $this->database->exec(
            "INSERT INTO setting (id, refresh_token, npsso, scanning, scan_progress) VALUES (1, 'refresh-token', '', 'queued-player', NULL)"
        );

        $this->logger = new Psn100Logger($this->database);
        $this->sleptSeconds = [];
        $this->workerScanCoordinator = new WorkerScanCoordinator($this->database);
    }

    public function testAWorkerThatDoesNotExistIsReported(): void
    {
        try {
            $this->loginSession([])->authenticate(999);
            $this->fail('Expected RuntimeException for unknown worker id.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Worker 999 not found in setting table', $exception->getMessage());
        }

        $this->assertSame(['Worker 999 not found in setting table'], $this->fetchLog());
    }

    public function testAProblemAtSonyIsWaitedOutAndTheScanKept(): void
    {
        $problems = [
            new PsnConnectionException('cURL error 6: Could not resolve host'),
            new PsnHttpResponse(503, [], ''),
            FakePsnHttpTransport::json(['unexpected' => 'shape']),
        ];

        foreach ($problems as $problem) {
            $this->sleptSeconds = [];
            $result = $this->loginSession([$problem, self::tokens()])->authenticate(1);

            $this->assertSame('access', $result['login']->accessToken());
            $this->assertSame('1', (string) $result['worker']['id']);
            $this->assertSame([60], $this->sleptSeconds);
            $this->assertSame('queued-player', $this->fetchSetting(1)['scanning']);
            $this->assertSame(
                'Encountered a login problem. Waiting 1 minute before retrying.',
                json_decode((string) $this->fetchSetting(1)['scan_progress'], true)['title']
            );
        }

        $this->assertSame([], $this->fetchLog());
    }

    public function testAWorkerThatSonyDoesNotLetInGivesUpItsScan(): void
    {
        foreach ([400, 401] as $statusCode) {
            $this->sleptSeconds = [];
            $refusal = FakePsnHttpTransport::json(['error' => 'invalid_grant'], $statusCode);

            $this->loginSession([$refusal, self::tokens()])->authenticate(1);

            $this->assertSame([60 * 30], $this->sleptSeconds);
        }

        $this->assertSame('1', (string) $this->fetchSetting(1)['scanning']);
        $this->assertSame(null, $this->fetchSetting(1)['scan_progress']);
        $this->assertSame(["Can't login with worker 1", "Can't login with worker 1"], $this->fetchLog());
    }

    public function testAnNpssoThatSonyDoesNotAcceptIsNotTriedForAWhile(): void
    {
        $this->database->exec("UPDATE setting SET refresh_token = '', npsso = 'old-npsso'");

        $this->loginSession([
            new PsnHttpResponse(302, [], ''),
            new PsnHttpResponse(302, ['location' => 'com.scee.psxandroid.scecompcall://redirect?code=v3.abc'], ''),
            self::tokens(),
        ])->authenticate(1);

        $this->assertSame([60 * 30], $this->sleptSeconds);
    }

    /**
     * @param list<PsnHttpResponse|PsnConnectionException> $answers what Sony answers, in order
     */
    private function loginSession(array $answers): CronWorkerLoginSession
    {
        $transport = new FakePsnHttpTransport($answers);

        return new CronWorkerLoginSession(
            $this->database,
            new PlayStationWorkerAuthenticator(
                static fn (): array => [],
                static fn () => null,
                loginFactory: static fn (): PsnLogin => new PsnLogin($transport),
            ),
            $this->workerScanCoordinator,
            $this->logger,
            function (int $seconds): void {
                $this->sleptSeconds[] = $seconds;
            },
        );
    }

    private static function tokens(): PsnHttpResponse
    {
        return FakePsnHttpTransport::json(['access_token' => 'access', 'refresh_token' => 'next-refresh']);
    }

    /**
     * @return list<string>
     */
    private function fetchLog(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * @return array{scanning: mixed, scan_progress: mixed}
     */
    private function fetchSetting(int $workerId): array
    {
        $settingQuery = $this->database->query(
            sprintf('SELECT scanning, scan_progress FROM setting WHERE id = %d', $workerId)
        );
        $setting = $settingQuery !== false ? $settingQuery->fetch(PDO::FETCH_ASSOC) : false;
        $this->assertTrue(is_array($setting));

        return $setting;
    }
}
