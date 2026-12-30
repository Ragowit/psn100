<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\Worker;
use PSN100\Admin\WorkerService;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnHttpTransport;
use PSN100\PlayStation\PsnLogin;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\Psn100Logger;
use RuntimeException;

/**
 * A scan worker's access to Sony: with its own account, and with another worker's to compare the answers.
 *
 * Sony counts a login like any other request, so one is used for many players. It is only given up when it gets old,
 * or when something goes wrong, because the login may be the reason.
 */
final class ScanWorkerClients
{
    /** The rate limit is said to be counted over 15 minutes. */
    private const int MAX_RATE_LIMIT_WAIT_SECONDS = 900;

    /** Shorter waits are not worth a message. */
    private const int REPORTED_WAIT_SECONDS = 10;

    private readonly WorkerService $workerService;

    private readonly PlayStationWorkerAuthenticator $authenticator;

    /**
     * Both connections stay open from one player to the next. An answer never comes over the connection of the
     * answer that it is compared with.
     */
    private readonly PsnHttpTransport $transport;
    private readonly PsnHttpTransport $verificationTransport;

    private ?PsnLogin $login = null;
    private ?PsnClient $client = null;

    private ?PsnLogin $verificationLogin = null;
    private ?PsnClient $verificationClient = null;

    /**
     * @param \Closure(int): mixed $sleeper
     * @param \Closure(): PsnHttpTransport $transportFactory
     */
    public function __construct(
        PDO $database,
        private readonly int $workerId,
        private readonly ScanWorkerStatus $status,
        private readonly Psn100Logger $logger,
        private readonly \Closure $sleeper,
        \Closure $transportFactory,
    ) {
        $this->workerService = new WorkerService($database);
        $this->authenticator = PlayStationWorkerAuthenticator::fromWorkerService(
            $this->workerService,
            static function (int $workerId, string $message) use ($logger): void {
                $logger->log(sprintf('Failed to persist refresh token for worker %d: %s', $workerId, $message));
            },
            static fn (): PsnLogin => new PsnLogin($transportFactory()),
        );
        $this->transport = $transportFactory();
        $this->verificationTransport = $transportFactory();
    }

    /**
     * Waits for as long as it takes when the worker can't log in.
     */
    public function client(): PsnClient
    {
        if ($this->client === null || $this->login?->isFresh() !== true) {
            $this->login = $this->logIn();
            $this->client = $this->createClient($this->login, $this->transport);
        }

        return $this->client;
    }

    /**
     * @throws RestartScanException When no other worker can log in.
     */
    public function verificationClient(): PsnClient
    {
        if ($this->verificationClient === null || $this->verificationLogin?->isFresh() !== true) {
            $this->verificationLogin = $this->logInAnotherWorker();
            $this->verificationClient = $this->createClient($this->verificationLogin, $this->verificationTransport);
        }

        return $this->verificationClient;
    }

    public function forgetLogins(): void
    {
        $this->client = null;
        $this->verificationClient = null;
    }

    private function logIn(): PsnLogin
    {
        while (true) {
            $worker = $this->fetchWorker();

            try {
                return $this->authenticator->authenticateWorker($worker);
            } catch (RuntimeException $exception) {
                if (
                    $exception instanceof PsnException
                    && $exception->isTransient()
                    && !$exception instanceof PsnUnauthorizedException
                ) {
                    // Sony can't be reached. That says nothing about the credentials.
                    $this->status->waitBeforeRetrying('Encountered a login problem.', 60);

                    continue;
                }

                $this->logger->log("Can't login with worker " . $this->workerId);
                $this->status->releasePlayer();
                ($this->sleeper)(60 * 30);
            }
        }
    }

    private function fetchWorker(): Worker
    {
        $worker = array_find(
            $this->workerService->fetchWorkers(),
            fn (Worker $worker): bool => $worker->getId() === $this->workerId
        );

        return $worker
            ?? throw new RuntimeException(sprintf('Worker %d is not in the setting table.', $this->workerId));
    }

    private function logInAnotherWorker(): PsnLogin
    {
        try {
            return $this->authenticator->authenticateWithDifferentWorker($this->workerId);
        } catch (RuntimeException $exception) {
            throw new RestartScanException('No different verification worker is available.', 60, $exception);
        }
    }

    /**
     * The client waits as long as Sony asks for when the rate limit is reached. Starting the scan over would only
     * add more requests.
     */
    private function createClient(PsnLogin $login, PsnHttpTransport $transport): PsnClient
    {
        return PsnClient::fromLogin(
            $login,
            $transport,
            function (int $seconds): void {
                if ($seconds >= self::REPORTED_WAIT_SECONDS) {
                    $this->status->showMessage(
                        sprintf('The PlayStation API asked us to wait %d seconds.', $seconds)
                    );
                }

                ($this->sleeper)($seconds);
            },
            self::MAX_RATE_LIMIT_WAIT_SECONDS,
        );
    }
}
