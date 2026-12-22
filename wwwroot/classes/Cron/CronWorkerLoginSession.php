<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use Exception;
use PDO;
use PSN100\Admin\PlayStationWorkerAuthenticator;
use PSN100\Admin\Worker;
use PSN100\Psn100Logger;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Tustin\Haste\Exception\UnauthorizedHttpException;
use Tustin\PlayStation\Client;
use TypeError;

/**
 * Loads a worker row from the setting table and authenticates with infinite retry.
 *
 * Extracted from ThirtyMinuteCronJob so login backoff and release behavior can be
 * tested without running the full player scan loop.
 */
final readonly class CronWorkerLoginSession
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    public function __construct(
        private PDO $database,
        private PlayStationWorkerAuthenticator $workerAuthenticator,
        private WorkerScanCoordinator $workerScanCoordinator,
        private Psn100Logger $logger,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    /**
     * @return array{client: Client, worker: array<string, mixed>}
     */
    public function authenticate(int $workerId): array
    {
        while (true) {
            $worker = $this->loadWorkerRow($workerId);

            try {
                $workerAccount = new Worker(
                    (int) $worker['id'],
                    (string) ($worker['refresh_token'] ?? ''),
                    (string) ($worker['npsso'] ?? ''),
                    '',
                    new DateTimeImmutable('1970-01-01 00:00:00'),
                    null,
                );
                $client = $this->workerAuthenticator->authenticateWorker($workerAccount);

                return [
                    'client' => $client,
                    'worker' => $worker,
                ];
            } catch (TypeError) {
                $this->workerScanCoordinator->setWaitingScanProgress(
                    (int) $worker['id'],
                    'Encountered a login problem. Waiting 1 minute before retrying.'
                );
                $this->pause(60);
            } catch (Exception $exception) {
                if (PsnHttpExceptionClassifier::isTransient($exception) && !$this->isRejectedLogin($exception)) {
                    // A short network problem, not bad credentials: do not idle the worker for half an hour.
                    $this->workerScanCoordinator->setWaitingScanProgress(
                        (int) $worker['id'],
                        'Encountered a login problem. Waiting 1 minute before retrying.'
                    );
                    $this->pause(60);

                    continue;
                }

                $this->logger->log("Can't login with worker " . $worker['id']);

                $this->workerScanCoordinator->releaseWorkerFromCurrentScan((int) $worker['id']);

                $this->pause(60 * 30);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function loadWorkerRow(int $workerId): array
    {
        $query = $this->database->prepare(
            'SELECT
                id,
                refresh_token,
                npsso,
                scanning
            FROM
                setting
            WHERE
                id = :id'
        );
        $query->bindValue(':id', $workerId, PDO::PARAM_INT);
        $query->execute();
        $worker = $query->fetch(PDO::FETCH_ASSOC);

        if ($worker === false) {
            $message = sprintf(
                'Worker %d not found in setting table',
                $workerId
            );
            $this->logger->log($message);

            throw new RuntimeException($message);
        }

        return $worker;
    }

    private function isRejectedLogin(Exception $exception): bool
    {
        return $exception instanceof UnauthorizedHttpException
            || PsnHttpExceptionClassifier::determineStatusCode($exception) === 401;
    }

    private function pause(int $seconds): void
    {
        ($this->sleeper)($seconds);
    }
}
