<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Cron\ThirtyMinuteCronJob;
use PSN100\PlayStationClientFactory;
use RuntimeException;
use Throwable;
use Tustin\PlayStation\Client;
use TypeError;

/**
 * Authenticates PlayStation API worker accounts and persists refreshed tokens.
 *
 * Centralizes login orchestration that was previously duplicated across
 * PsnGameLookupService, GameRescanService, and ThirtyMinuteCronJob.
 */
final readonly class PlayStationWorkerAuthenticator
{
    private const \Closure DEFAULT_CLIENT_FACTORY = static function (): object {
        return PlayStationClientFactory::create();
    };

    private const \Closure DEFAULT_REFRESH_TOKEN_SAVER = static function (
        int $workerId,
        #[\SensitiveParameter] string $refreshToken,
    ): void {
    };

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /**
     * @var \Closure(): iterable<Worker>
     */
    private \Closure $workerFetcher;

    /**
     * @var \Closure(): Client
     */
    private \Closure $clientFactory;

    /**
     * @var \Closure(int, string): void
     */
    private \Closure $refreshTokenSaver;

    /**
     * @var \Closure(int): void
     */
    private \Closure $sleeper;

    /**
     * @var \Closure(int, string): void|null
     */
    private ?\Closure $refreshTokenPersistenceFailureHandler;

    public function __construct(
        callable $workerFetcher,
        ?callable $clientFactory = null,
        ?callable $refreshTokenSaver = null,
        ?callable $sleeper = null,
        ?callable $refreshTokenPersistenceFailureHandler = null,
    ) {
        $this->workerFetcher = $workerFetcher(...);
        $this->clientFactory = ($clientFactory ?? self::DEFAULT_CLIENT_FACTORY)(...);
        $this->refreshTokenSaver = ($refreshTokenSaver ?? self::DEFAULT_REFRESH_TOKEN_SAVER)(...);
        $this->sleeper = ($sleeper ?? self::DEFAULT_SLEEPER)(...);
        $this->refreshTokenPersistenceFailureHandler = $refreshTokenPersistenceFailureHandler !== null
            ? $refreshTokenPersistenceFailureHandler(...)
            : null;
    }

    #[\NoDiscard]
    public static function fromWorkerService(
        WorkerService $workerService,
        ?callable $clientFactory = null,
        ?callable $refreshTokenPersistenceFailureHandler = null,
    ): self {
        return new self(
            static fn (): array => $workerService->fetchWorkers(),
            $clientFactory,
            static function (int $workerId, #[\SensitiveParameter] string $refreshToken) use ($workerService): void {
                $workerService->updateWorkerRefreshToken($workerId, $refreshToken);
            },
            null,
            $refreshTokenPersistenceFailureHandler,
        );
    }

    /**
     * @return Client Authenticated PlayStation API client.
     */
    public function authenticateWorker(Worker $worker): object
    {
        $refreshToken = $worker->getRefreshToken();
        $npsso = $worker->getNpsso();

        if ($refreshToken === '' && $npsso === '') {
            throw new RuntimeException('Worker has no credentials configured.');
        }

        $client = ($this->clientFactory)();
        $this->loginClient($client, $refreshToken, $npsso);
        $this->persistRefreshTokenBestEffort($worker->getId(), $client);

        return $client;
    }

    /**
     * @return Client Authenticated PlayStation API client.
     */
    public function authenticateWithNextAvailableWorker(): object
    {
        foreach (($this->workerFetcher)() as $worker) {
            if (!$worker instanceof Worker) {
                continue;
            }

            try {
                return $this->authenticateWorker($worker);
            } catch (Throwable) {
                continue;
            }
        }

        throw new RuntimeException('Unable to login to any worker accounts.');
    }

    /**
     * @return Client Authenticated PlayStation API client for a worker other than the excluded worker.
     */
    public function authenticateWithDifferentWorker(int $excludedWorkerId): object
    {
        foreach (($this->workerFetcher)() as $worker) {
            if (!$worker instanceof Worker || $worker->getId() === $excludedWorkerId) {
                continue;
            }

            try {
                return $this->authenticateWorker($worker);
            } catch (Throwable) {
                continue;
            }
        }

        throw new RuntimeException(sprintf(
            'Unable to login to a verification worker other than worker %d.',
            $excludedWorkerId,
        ));
    }

    /**
     * @param callable(int, Throwable): void|null $onLoginFailure
     * @return Client Authenticated PlayStation API client.
     */
    public function authenticateWithRetry(
        int $retryDelaySeconds = 300,
        ?callable $onLoginFailure = null,
    ): object {
        $onLoginFailureClosure = $onLoginFailure !== null
            ? $onLoginFailure(...)
            : null;

        while (true) {
            foreach (($this->workerFetcher)() as $worker) {
                if (!$worker instanceof Worker) {
                    continue;
                }

                try {
                    return $this->authenticateWorker($worker);
                } catch (TypeError) {
                    // Something odd, try next worker.
                } catch (Throwable $exception) {
                    if ($onLoginFailureClosure !== null) {
                        $onLoginFailureClosure($worker->getId(), $exception);
                    }
                }
            }

            ($this->sleeper)($retryDelaySeconds);
        }
    }

    private function loginClient(
        object $client,
        #[\SensitiveParameter] string $refreshToken,
        #[\SensitiveParameter] string $npsso,
    ): void {
        if ($refreshToken !== '' && method_exists($client, 'loginWithRefreshToken')) {
            try {
                $client->loginWithRefreshToken($refreshToken);

                return;
            } catch (Throwable $exception) {
                if ($npsso === '') {
                    throw $exception;
                }
            }
        }

        if ($npsso === '') {
            throw new RuntimeException('Worker has no credentials configured.');
        }

        if (!method_exists($client, 'loginWithNpsso')) {
            throw new RuntimeException('The PlayStation client does not support NPSSO authentication.');
        }

        $client->loginWithNpsso($npsso);
    }

    private function persistRefreshTokenBestEffort(int $workerId, object $client): void
    {
        try {
            $this->saveRefreshToken($workerId, $client);
        } catch (Throwable $exception) {
            if ($this->refreshTokenPersistenceFailureHandler !== null) {
                ($this->refreshTokenPersistenceFailureHandler)($workerId, $exception->getMessage());
            }
        }
    }

    private function saveRefreshToken(int $workerId, object $client): void
    {
        if (!method_exists($client, 'getRefreshToken')) {
            return;
        }

        $refreshToken = $client->getRefreshToken();
        if (!is_object($refreshToken) || !method_exists($refreshToken, 'getToken')) {
            return;
        }

        $tokenValue = $refreshToken->getToken();
        if (!is_string($tokenValue) || $tokenValue === '') {
            return;
        }

        ($this->refreshTokenSaver)($workerId, $tokenValue);
    }
}
