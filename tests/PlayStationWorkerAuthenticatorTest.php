<?php

declare(strict_types=1);

use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\Worker;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnLogin;
use PSN100\PlayStation\PsnLoginRejectedException;
use PSN100\ScanProgress;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class PlayStationWorkerAuthenticatorTest extends TestCase
{
    /** @var list<Worker> */
    private array $workers = [];

    /** @var array<int, string> the saved refresh tokens by worker */
    private array $savedTokens = [];

    /** @var list<string> */
    private array $saveFailures = [];

    private FakePsnHttpTransport $transport;

    protected function setUp(): void
    {
        $this->workers = [];
        $this->savedTokens = [];
        $this->saveFailures = [];
    }

    public function testTheRefreshTokenIsUsedAndReplaced(): void
    {
        $login = $this->authenticator([$this->tokens('access', 'next-refresh')])
            ->authenticateWorker(self::worker(1, 'refresh', 'npsso'));

        $this->assertSame('access', $login->accessToken());
        $this->assertSame('refresh', $this->transport->forms[0]['refresh_token']);
        $this->assertSame([1 => 'next-refresh'], $this->savedTokens);
    }

    public function testTheNpssoIsUsedWhenSonyDoesNotAcceptTheRefreshToken(): void
    {
        $refusal = FakePsnHttpTransport::json(['error' => 'invalid_grant'], 400);

        $login = $this->authenticator([$refusal, $this->code(), $this->tokens('access', 'new-refresh')])
            ->authenticateWorker(self::worker(1, 'old-refresh', 'npsso'));

        $this->assertSame('access', $login->accessToken());
        $this->assertSame('npsso=npsso', $this->transport->headers[1]['Cookie']);
        $this->assertSame([1 => 'new-refresh'], $this->savedTokens);
    }

    public function testAnOutageIsNotReportedAsARejectedNpsso(): void
    {
        $outage = new PsnConnectionException('Could not resolve host');
        $refusal = FakePsnHttpTransport::json(['error' => 'invalid_grant'], 400);
        $rejection = new PsnHttpResponse(302, [], '');

        $this->assertLoginFails($outage::class, [$outage, $rejection]);
        $this->assertLoginFails(PsnLoginRejectedException::class, [$refusal, $rejection]);
    }

    public function testAWorkerNeedsCredentials(): void
    {
        try {
            $this->authenticator([])->authenticateWorker(self::worker(1));
            $this->fail('Expected the login to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Worker has no credentials configured.', $exception->getMessage());
        }
    }

    public function testATokenThatCanNotBeSavedDoesNotStopTheLogin(): void
    {
        $authenticator = new PlayStationWorkerAuthenticator(
            static fn (): array => [],
            static fn () => throw new RuntimeException('Database unavailable.'),
            function (int $workerId, string $message): void {
                $this->saveFailures[] = "{$workerId}: {$message}";
            },
            fn (): PsnLogin => new PsnLogin(new FakePsnHttpTransport([$this->tokens('access', 'next')])),
        );

        $this->assertSame('access', $authenticator->authenticateWorker(self::worker(5, 'refresh'))->accessToken());
        $this->assertSame(['5: Database unavailable.'], $this->saveFailures);
    }

    public function testTheFirstWorkerThatCanLogInIsUsed(): void
    {
        $this->workers = [self::worker(1), self::worker(2, 'refresh-2'), self::worker(3, 'refresh-3')];
        $authenticator = $this->authenticator([$this->tokens('second')]);

        $this->assertSame('second', $authenticator->authenticateWithNextAvailableWorker()->accessToken());
        // Nobody asked for the third one.
        $this->assertCount(1, $this->transport->urls);
    }

    public function testEveryWorkerIsVerifiedByAnotherOne(): void
    {
        $this->workers = [
            self::worker(4, 'refresh-4'),
            self::worker(2, 'refresh-2'),
            self::worker(3),
            self::worker(1, 'refresh-1'),
        ];
        $verifiers = [];

        foreach ([1, 2, 3, 4] as $workerId) {
            $login = $this->authenticator([$this->tokens('access')])->authenticateWithDifferentWorker($workerId);
            $this->assertSame('access', $login->accessToken());
            $verifiers[$workerId] = $this->transport->forms[0]['refresh_token'];
        }

        // The third one can't log in.
        $this->assertSame([1 => 'refresh-2', 'refresh-4', 'refresh-4', 'refresh-1'], $verifiers);
    }

    public function testTwoDifferentWorkersLogIn(): void
    {
        $this->workers = [self::worker(1, 'refresh-1'), self::worker(2), self::worker(3, 'refresh-3')];

        $logins = $this->authenticator([$this->tokens('first'), $this->tokens('third')])->authenticateTwoWorkers();

        $this->assertSame(
            ['first', 'third'],
            array_map(static fn (PsnLogin $login): string => $login->accessToken(), $logins)
        );
    }

    public function testItIsReportedWhenTooFewWorkersCanLogIn(): void
    {
        $this->workers = [self::worker(1), self::worker(2, 'refresh')];
        $attempts = [
            'Unable to login to two worker accounts.'
                => static fn (PlayStationWorkerAuthenticator $authenticator) => $authenticator->authenticateTwoWorkers(),
            'Unable to login to a verification worker other than worker 2.'
                => static fn (PlayStationWorkerAuthenticator $authenticator)
                    => $authenticator->authenticateWithDifferentWorker(2),
        ];

        foreach ($attempts as $message => $attempt) {
            $this->assertFailure($message, fn () => $attempt($this->authenticator([$this->tokens('access')])));
        }

        $this->workers = [];
        $this->assertFailure(
            'Unable to login to any worker accounts.',
            fn () => $this->authenticator([])->authenticateWithNextAvailableWorker()
        );
    }

    /**
     * @param class-string<Throwable> $expected
     * @param list<PsnHttpResponse|PsnConnectionException> $answers
     */
    private function assertLoginFails(string $expected, array $answers): void
    {
        try {
            $this->authenticator($answers)->authenticateWorker(self::worker(1, 'refresh', 'old-npsso'));
            $this->fail('Expected the login to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame($expected, $exception::class);
        }
    }

    private function assertFailure(string $message, Closure $attempt): void
    {
        try {
            $attempt();
            $this->fail('Expected a failure: ' . $message);
        } catch (RuntimeException $exception) {
            $this->assertSame($message, $exception->getMessage());
        }
    }

    /**
     * @param list<PsnHttpResponse|PsnConnectionException> $answers what Sony answers all workers, in order
     */
    private function authenticator(array $answers): PlayStationWorkerAuthenticator
    {
        $this->transport = new FakePsnHttpTransport($answers);

        return new PlayStationWorkerAuthenticator(
            fn (): array => $this->workers,
            function (int $workerId, string $refreshToken): void {
                $this->savedTokens[$workerId] = $refreshToken;
            },
            loginFactory: fn (): PsnLogin => new PsnLogin($this->transport),
        );
    }

    private function tokens(string $accessToken, string $refreshToken = ''): PsnHttpResponse
    {
        return FakePsnHttpTransport::json(['access_token' => $accessToken, 'refresh_token' => $refreshToken]);
    }

    private function code(): PsnHttpResponse
    {
        return new PsnHttpResponse(302, ['location' => 'com.scee.psxandroid.scecompcall://redirect?code=v3.abc'], '');
    }

    private static function worker(int $id, string $refreshToken = '', string $npsso = ''): Worker
    {
        return new Worker($id, $refreshToken, $npsso, '', new DateTimeImmutable('2024-01-01'), ScanProgress::fromJson(null));
    }
}
