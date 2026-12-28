<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use JsonException;
use PDO;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnLogin;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Throwable;

final readonly class PsnPlayerLookupService
{
    private PlayStationWorkerAuthenticator $workerAuthenticator;

    /**
     * @param callable(): iterable<Worker> $workerFetcher
     * @param null|callable(): PsnLogin $loginFactory
     * @param null|\Closure(PsnLogin): PsnClient $psnClientFactory Turns the login into the client that sends the
     *     requests. Null sends them with what the login factory returned.
     */
    public function __construct(
        callable $workerFetcher,
        ?callable $loginFactory = null,
        ?callable $refreshTokenSaver = null,
        private ?\Closure $psnClientFactory = null,
    ) {
        $this->workerAuthenticator = new PlayStationWorkerAuthenticator(
            $workerFetcher,
            $loginFactory,
            $refreshTokenSaver,
        );
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $workerService = new WorkerService($database);

        return new self(
            static fn (): array => $workerService->fetchWorkers(),
            null,
            static fn (
                int $workerId,
                #[\SensitiveParameter
            ] string $refreshToken): bool => $workerService->updateWorkerRefreshToken($workerId, $refreshToken),
            static fn (PsnLogin $login): PsnClient => PsnClient::fromLogin($login),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function lookup(string $onlineId): array
    {
        $normalizedOnlineId = trim($onlineId);

        if ($normalizedOnlineId === '') {
            throw new InvalidArgumentException('Online ID cannot be blank.');
        }

        $login = $this->workerAuthenticator->authenticateWithNextAvailableWorker();
        $client = $this->psnClientFactory === null ? $login : ($this->psnClientFactory)($login);

        try {
            $profile = $this->executeUserProfileRequest($client, $normalizedOnlineId);
            $normalizedProfile = $this->normalizeProfileResponse($profile);
        } catch (Throwable $exception) {
            $statusCode = PsnHttpExceptionClassifier::determineStatusCode($exception);

            if ($statusCode === 404) {
                throw new PsnPlayerLookupException(
                    sprintf('Player "%s" was not found.', $normalizedOnlineId),
                    $statusCode,
                    $exception
                );
            }

            throw new PsnPlayerLookupException(
                'Failed to retrieve the player profile from PlayStation Network. Please try again later.',
                $statusCode,
                $exception
            );
        }

        $trophySummary = null;

        try {
            $trophySummary = $this->fetchTrophySummary($client, $normalizedProfile);
        } catch (Throwable) {
            $trophySummary = null;
        }

        if ($trophySummary !== null) {
            $normalizedProfile['trophySummary'] = $trophySummary;
        }

        return $normalizedProfile;
    }

    private function executeUserProfileRequest(object $client, string $onlineId): mixed
    {
        if (!method_exists($client, 'get')) {
            throw new RuntimeException('The PlayStation client does not support profile requests.');
        }

        $path = sprintf(
            'https://us-prof.np.community.playstation.net/userProfile/v1/users/%s/profile2',
            rawurlencode($onlineId)
        );

        $query = [
            'fields' => 'accountId,onlineId,currentOnlineId,npId',
        ];

        return $client->get($path, $query, ['content-type' => 'application/json']);
    }

    /**
     * @param array<string, mixed> $profile
     * @return array<string, mixed>|null
     */
    private function fetchTrophySummary(object $client, array $profile): ?array
    {
        if (!method_exists($client, 'get')) {
            return null;
        }

        $accountId = $profile['profile']['accountId'] ?? null;

        if (!is_string($accountId) || $accountId === '') {
            return null;
        }

        $path = sprintf(
            'https://m.np.playstation.com/api/trophy/v1/users/%s/trophySummary',
            rawurlencode($accountId)
        );

        $summary = $client->get($path, [], ['content-type' => 'application/json']);
        $normalizedSummary = $this->normalizeProfileResponse($summary);

        return $normalizedSummary === [] ? null : $normalizedSummary;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeProfileResponse(mixed $profile): array
    {
        if (is_array($profile)) {
            return $profile;
        }

        if (is_object($profile)) {
            try {
                $decoded = $profile
                    |> (fn (object $value): string => json_encode($value, JSON_THROW_ON_ERROR))
                    |> (fn (string $json): mixed => json_decode($json, true, 512, JSON_THROW_ON_ERROR));

                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (JsonException) {
            }

            return get_object_vars($profile);
        }

        return [];
    }
}
