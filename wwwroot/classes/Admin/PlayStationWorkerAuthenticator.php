<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnLogin;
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
     * @param \Closure(): PsnLogin $loginFactory
     */
    #[\NoDiscard]
    public static function fromWorkerService(
        WorkerService $workerService,
        \Closure $saveFailureHandler = self::DEFAULT_SAVE_FAILURE_HANDLER,
        \Closure $loginFactory = self::DEFAULT_LOGIN_FACTORY,
    ): self {
        return new self(
            static fn (): array => $workerService->fetchWorkers(),
            static fn (int $workerId, string $refreshToken): bool
                => $workerService->saveWorkerCredential($workerId, WorkerCredentialField::RefreshToken, $refreshToken),
            $saveFailureHandler,
            $loginFactory,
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
        return $this->logInWorkers(($this->workerFetcher)())->current()
            ?? throw new RuntimeException('Unable to login to any worker accounts.');
    }

    /**
     * Goes round from the next number. That way each account only has one other worker to serve, even when all of them
     * ask, and a worker that Sony has told to wait only holds up one other.
     */
    public function authenticateWithDifferentWorker(int $excludedWorkerId): PsnLogin
    {
        $workers = array_filter(
            [...($this->workerFetcher)()],
            static fn (Worker $worker): bool => $worker->getId() !== $excludedWorkerId
        );
        usort($workers, static fn (Worker $left, Worker $right): int
            => [$left->getId() < $excludedWorkerId, $left->getId()]
                <=> [$right->getId() < $excludedWorkerId, $right->getId()]);

        return $this->logInWorkers($workers)->current() ?? throw new RuntimeException(sprintf(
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
        $logins = $this->logInWorkers(($this->workerFetcher)());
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
     * @param iterable<Worker> $workers
     * @return \Generator<int, PsnLogin>
     */
    private function logInWorkers(iterable $workers): \Generator
    {
        foreach ($workers as $worker) {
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
        } catch (PsnException $refreshFailure) {
            if ($npsso === '') {
                throw $refreshFailure;
            }

            try {
                $login->loginWithNpsso($npsso);
            } catch (PsnException $npssoFailure) {
                // An old NPSSO says nothing about the refresh token, which may work again in a minute.
                throw $refreshFailure->isTransient() ? $refreshFailure : $npssoFailure;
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
