<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PlayStation\PsnLogin;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Throwable;

/**
 * Logs in to Sony with the accounts of the scan workers, and saves the refresh tokens for the next time.
 */
final readonly class PlayStationWorkerAuthenticator
{
    private const \Closure DEFAULT_LOGIN_FACTORY = static function (): PsnLogin {
        return new PsnLogin();
    };

    private const \Closure DEFAULT_SAVE_FAILURE_HANDLER = static function (int $workerId, string $message): void {
    };

    /**
     * @param \Closure(): iterable<Worker> $workerFetcher
     * @param \Closure(int, string): mixed $refreshTokenSaver receives the worker's id and the new token
     * @param \Closure(int, string): void $saveFailureHandler receives the worker's id and what went wrong
     * @param \Closure(): PsnLogin $loginFactory
     */
    public function __construct(
        private \Closure $workerFetcher,
        private \Closure $refreshTokenSaver,
        private \Closure $saveFailureHandler = self::DEFAULT_SAVE_FAILURE_HANDLER,
        private \Closure $loginFactory = self::DEFAULT_LOGIN_FACTORY,
    ) {
    }

    /**
     * @param \Closure(int, string): void $saveFailureHandler receives the worker's id and what went wrong
     */
    #[\NoDiscard]
    public static function fromWorkerService(
        WorkerService $workerService,
        \Closure $saveFailureHandler = self::DEFAULT_SAVE_FAILURE_HANDLER,
    ): self {
        return new self(
            static fn (): array => $workerService->fetchWorkers(),
            $workerService->updateWorkerRefreshToken(...),
            $saveFailureHandler,
        );
    }

    public function authenticateWorker(Worker $worker): PsnLogin
    {
        $refreshToken = $worker->getRefreshToken();
        $npsso = $worker->getNpsso();

        if ($refreshToken === '' && $npsso === '') {
            throw new RuntimeException('Worker has no credentials configured.');
        }

        $login = ($this->loginFactory)();
        $this->logIn($login, $refreshToken, $npsso);
        $this->saveRefreshToken($worker->getId(), $login);

        return $login;
    }

    public function authenticateWithNextAvailableWorker(): PsnLogin
    {
        return $this->logInWorkers()->current()
            ?? throw new RuntimeException('Unable to login to any worker accounts.');
    }

    public function authenticateWithDifferentWorker(int $excludedWorkerId): PsnLogin
    {
        return $this->logInWorkers($excludedWorkerId)->current() ?? throw new RuntimeException(sprintf(
            'Unable to login to a verification worker other than worker %d.',
            $excludedWorkerId,
        ));
    }

    /**
     * For data that has to be the same whoever asks for it.
     *
     * @return array{PsnLogin, PsnLogin}
     */
    public function authenticateTwoWorkers(): array
    {
        $logins = $this->logInWorkers();
        $firstLogin = $logins->current();
        $logins->next();
        $secondLogin = $logins->current();

        if ($firstLogin === null || $secondLogin === null) {
            throw new RuntimeException('Unable to login to two worker accounts.');
        }

        return [$firstLogin, $secondLogin];
    }

    /**
     * Logs in to one worker after the other, as they are asked for. Those that can't log in are left out.
     *
     * @return \Generator<int, PsnLogin>
     */
    private function logInWorkers(?int $excludedWorkerId = null): \Generator
    {
        foreach (($this->workerFetcher)() as $worker) {
            if ($worker->getId() === $excludedWorkerId) {
                continue;
            }

            try {
                $login = $this->authenticateWorker($worker);
            } catch (Throwable) {
                continue;
            }

            yield $login;
        }
    }

    private function logIn(
        PsnLogin $login,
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
     * The login works without it, so a failure must not stop anything.
     */
    private function saveRefreshToken(int $workerId, PsnLogin $login): void
    {
        $refreshToken = $login->refreshToken();

        if ($refreshToken === '') {
            return;
        }

        try {
            ($this->refreshTokenSaver)($workerId, $refreshToken);
        } catch (Throwable $exception) {
            ($this->saveFailureHandler)($workerId, $exception->getMessage());
        }
    }
}
