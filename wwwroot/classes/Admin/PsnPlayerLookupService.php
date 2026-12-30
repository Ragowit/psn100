<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnNotFoundException;
use RuntimeException;

/**
 * Shows an admin what Sony has about a player.
 */
final readonly class PsnPlayerLookupService
{
    /**
     * @param \Closure(): PsnClient $clientFactory logs in to a worker account
     */
    public function __construct(private \Closure $clientFactory)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $authenticator = PlayStationWorkerAuthenticator::fromWorkerService(new WorkerService($database));

        return new self(
            static fn (): PsnClient => PsnClient::fromLogin($authenticator->authenticateWithNextAvailableWorker())
        );
    }

    /**
     * @return array<array-key, mixed> Sony's answer, with the trophy summary of a player who shows it.
     */
    public function lookup(string $onlineId): array
    {
        $client = ($this->clientFactory)();

        try {
            $answer = $client->profileByOnlineId($onlineId);
        } catch (PsnNotFoundException $exception) {
            throw new RuntimeException(sprintf('Player "%s" was not found.', $onlineId), previous: $exception);
        }

        $accountId = $answer['profile']['accountId'] ?? null;

        if (!is_string($accountId) || $accountId === '') {
            return $answer;
        }

        try {
            $answer['trophySummary'] = $client->get(
                PsnClient::TROPHY_URL . 'users/' . rawurlencode($accountId) . '/trophySummary'
            );
        } catch (RuntimeException) {
            // Most likely a private profile. The rest is worth showing anyway.
        }

        return $answer;
    }
}
