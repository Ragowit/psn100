<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PlayStation\PsnLogin;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Throwable;

/**
 * Authenticates PlayStation API worker accounts and persists refreshed tokens.
 *
 * Centralizes login orchestration that was previously duplicated across
 * PsnGameLookupService, GameRescanService, and ThirtyMinuteCronJob.
 */
final readonly class PlayStationWorkerAuthenticator
{
    private const \Closure DEFAULT_LOGIN_FACTORY = static function (): PsnLogin {
        return new PsnLogin();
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
     * @var \Closure(): PsnLogin
     */
    private \Closure $loginFactory;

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
        ?callable $loginFactory = null,
        ?callable $refreshTokenSaver = null,
        ?callable $sleeper = null,
        ?callable $refreshTokenPersistenceFailureHandler = null,
    ) {
        $this->workerFetcher = $workerFetcher(...);
        $this->loginFactory = ($loginFactory ?? self::DEFAULT_LOGIN_FACTORY)(...);
        $this->refreshTokenSaver = ($refreshTokenSaver ?? self::DEFAULT_REFRESH_TOKEN_SAVER)(...);
        $this->sleeper = ($sleeper ?? self::DEFAULT_SLEEPER)(...);
        $this->refreshTokenPersistenceFailureHandler = $refreshTokenPersistenceFailureHandler !== null
            ? $refreshTokenPersistenceFailureHandler(...)
            : null;
    }

    #[\NoDiscard]
    public static function fromWorkerService(
        WorkerService $workerService,
        ?callable $loginFactory = null,
        ?callable $refreshTokenPersistenceFailureHandler = null,
    ): self {
        return new self(
            static fn (): array => $workerService->fetchWorkers(),
            $loginFactory,
            static function (int $workerId, #[\SensitiveParameter] string $refreshToken) use ($workerService): void {
                $workerService->updateWorkerRefreshToken($workerId, $refreshToken);
            },
            null,
            $refreshTokenPersistenceFailureHandler,
        );
    }

    /**
     * @return PsnLogin The login of a worker.
     */
    public function authenticateWorker(Worker $worker): object
    {
        $refreshToken = $worker->getRefreshToken();
        $npsso = $worker->getNpsso();

        if ($refreshToken === '' && $npsso === '') {
            throw new RuntimeException('Worker has no credentials configured.');
        }

        $login = ($this->loginFactory)();
        $this->logIn($login, $refreshToken, $npsso);
        $this->persistRefreshTokenBestEffort($worker->getId(), $login);

        return $login;
    }

    /**
     * @return PsnLogin The login of a worker.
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
     * @return PsnLogin The login of a worker other than the excluded worker.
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
     * @return PsnLogin The login of a worker.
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
                } catch (Throwable $exception) {
                    if ($onLoginFailureClosure !== null) {
                        $onLoginFailureClosure($worker->getId(), $exception);
                    }
                }
            }

            ($this->sleeper)($retryDelaySeconds);
        }
    }

    /**
     * @param PsnLogin $login
     */
    private function logIn(
        object $login,
        #[\SensitiveParameter] string $refreshToken,
        #[\SensitiveParameter] string $npsso,
    ): void {
        if ($refreshToken === '') {
            $login->loginWithNpsso($npsso);

            return;
        }

        try {
            $login->loginWithRefreshToken($refreshToken);
        } catch (Throwable $refreshFailure) {
            if ($npsso === '') {
                throw $refreshFailure;
            }

            try {
                $login->loginWithNpsso($npsso);
            } catch (Throwable $npssoFailure) {
                // An old NPSSO says nothing about the refresh token, which may work again in a minute.
                throw PsnHttpExceptionClassifier::isTransient($refreshFailure) ? $refreshFailure : $npssoFailure;
            }
        }
    }

    /**
     * @param PsnLogin $login
     */
    private function persistRefreshTokenBestEffort(int $workerId, object $login): void
    {
        try {
            $refreshToken = $login->refreshToken();

            if ($refreshToken !== '') {
                ($this->refreshTokenSaver)($workerId, $refreshToken);
            }
        } catch (Throwable $exception) {
            if ($this->refreshTokenPersistenceFailureHandler !== null) {
                ($this->refreshTokenPersistenceFailureHandler)($workerId, $exception->getMessage());
            }
        }
    }
}
