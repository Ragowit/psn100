<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use PDO;
use PSN100\CommaSeparatedValues;
use PSN100\NpServiceName;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnLogin;
use PSN100\PsnHttpExceptionClassifier;
use RuntimeException;
use Throwable;

final readonly class PsnGameLookupService
{
    /**
     * Title metadata that the trophyGroups endpoint returns next to the groups.
     */
    private const array TITLE_FIELDS = [
        'trophySetVersion',
        'trophyTitleName',
        'trophyTitleDetail',
        'trophyTitleIconUrl',
        'trophyTitlePlatform',
    ];

    private const int MAX_TROPHY_GROUP_ATTEMPTS = 3;
    private const int TROPHY_GROUP_RETRY_DELAY_SECONDS = 2;
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private PlayStationWorkerAuthenticator $workerAuthenticator;
    private PsnTrophyApiPayloadInspector $payloadInspector;
    private PsnTrophyGroupAssembler $trophyGroupAssembler;

    /**
     * @param null|\Closure(PsnLogin): PsnClient $trophyClientFactory Turns the client that logged in into the one
     *     that sends the trophy requests. Null sends them with the client that logged in.
     */
    public function __construct(
        private PDO $database,
        callable $workerFetcher,
        ?callable $clientFactory = null,
        ?callable $refreshTokenSaver = null,
        ?PlayStationWorkerAuthenticator $workerAuthenticator = null,
        ?PsnTrophyApiPayloadInspector $payloadInspector = null,
        ?PsnTrophyGroupAssembler $trophyGroupAssembler = null,
        private ?\Closure $trophyClientFactory = null,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
        $this->workerAuthenticator = $workerAuthenticator ?? new PlayStationWorkerAuthenticator(
            $workerFetcher,
            $clientFactory,
            $refreshTokenSaver,
        );
        $this->payloadInspector = $payloadInspector ?? new PsnTrophyApiPayloadInspector();
        $this->trophyGroupAssembler = $trophyGroupAssembler ?? new PsnTrophyGroupAssembler();
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $workerService = new WorkerService($database);

        return new self(
            $database,
            static fn (): array => $workerService->fetchWorkers(),
            null,
            static fn (
                int $workerId,
                #[\SensitiveParameter
            ] string $refreshToken): bool => $workerService->updateWorkerRefreshToken($workerId, $refreshToken),
            PlayStationWorkerAuthenticator::fromWorkerService($workerService),
            trophyClientFactory: static fn (PsnLogin $login): PsnClient => PsnClient::fromLogin($login),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function lookupByGameId(string $gameId): array
    {
        $normalizedGameId = trim($gameId);

        if ($normalizedGameId === '' || !ctype_digit($normalizedGameId)) {
            throw new InvalidArgumentException('Game ID must be a numeric value.');
        }

        $gameMetadata = $this->fetchGameMetadata((int) $normalizedGameId);

        if ($gameMetadata === null) {
            throw new PsnGameLookupException(sprintf('Game ID "%s" was not found.', $normalizedGameId));
        }

        return [
            'game' => [
                'id' => $gameMetadata['id'],
                'name' => $gameMetadata['name'],
                'npCommunicationId' => $gameMetadata['np_communication_id'],
            ],
            'trophyData' => $this->fetchTrophyDataForNpCommunicationId($gameMetadata['np_communication_id']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchTrophyDataForNpCommunicationId(
        string $npCommunicationId,
        ?object $authenticatedClient = null
    ): array {
        $normalizedNpCommunicationId = trim($npCommunicationId);
        if ($normalizedNpCommunicationId === '') {
            throw new InvalidArgumentException('NP communication ID must be provided.');
        }

        $client = $authenticatedClient ?? $this->createAuthenticatedClient();
        $preferredNpServiceName = $this->resolvePreferredNpServiceName($normalizedNpCommunicationId);

        try {
            $trophyRequestResult = $this->executeLookupRequest(
                $client,
                sprintf(
                    'https://m.np.playstation.com/api/trophy/v1/npCommunicationIds/%s/trophyGroups/all/trophies',
                    rawurlencode($normalizedNpCommunicationId)
                ),
                $preferredNpServiceName
            );
            $normalizedResponse = $this->payloadInspector->normalize($trophyRequestResult['payload']);
            $this->payloadInspector->assertMatchesRequested(
                $normalizedNpCommunicationId,
                $normalizedResponse,
                'all/trophies'
            );

            $trophyGroupsPath = sprintf(
                'https://m.np.playstation.com/api/trophy/v1/npCommunicationIds/%s/trophyGroups',
                rawurlencode($normalizedNpCommunicationId)
            );

            try {
                $normalizedGroupResponse = $this->fetchTrophyGroups(
                    $client,
                    $normalizedNpCommunicationId,
                    $trophyGroupsPath,
                    $trophyRequestResult['query']
                );
            } catch (Throwable $trophyGroupsException) {
                if (!PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName($trophyGroupsException)) {
                    throw $trophyGroupsException;
                }

                $fallbackQuery = $this->resolveAlternateQueryVariant(
                    $this->buildLookupQueryVariants($preferredNpServiceName),
                    $trophyRequestResult['query']
                );

                if ($fallbackQuery === null) {
                    throw $trophyGroupsException;
                }

                $trophyRequestResult = $this->executeLookupRequest(
                    $client,
                    sprintf(
                        'https://m.np.playstation.com/api/trophy/v1/npCommunicationIds/%s/trophyGroups/all/trophies',
                        rawurlencode($normalizedNpCommunicationId)
                    ),
                    null,
                    $fallbackQuery
                );
                $normalizedResponse = $this->payloadInspector->normalize($trophyRequestResult['payload']);
                $this->payloadInspector->assertMatchesRequested(
                    $normalizedNpCommunicationId,
                    $normalizedResponse,
                    'all/trophies'
                );

                $normalizedGroupResponse = $this->fetchTrophyGroups(
                    $client,
                    $normalizedNpCommunicationId,
                    $trophyGroupsPath,
                    $fallbackQuery
                );
            }
        } catch (Throwable $exception) {
            if ($exception instanceof PsnGameLookupException) {
                throw $exception;
            }

            $statusCode = PsnHttpExceptionClassifier::determineStatusCode($exception);

            throw new PsnGameLookupException(
                'Failed to retrieve trophy data from PlayStation Network. Please try again later.',
                $statusCode,
                $exception
            );
        }

        $normalizedResponse['trophyGroups'] = $this->trophyGroupAssembler->assemble(
            $normalizedResponse['trophies'] ?? null,
            $normalizedResponse['trophyGroups'] ?? null,
            $normalizedGroupResponse['trophyGroups'] ?? null,
        );
        $normalizedResponse['trophyTitle'] = array_intersect_key(
            $normalizedGroupResponse,
            array_flip(self::TITLE_FIELDS),
        );

        return $normalizedResponse;
    }

    /**
     * Sony sometimes answers with the groups of another, often popular, game. The icons give it
     * away, and a new request usually returns the right groups.
     *
     * The last answer is returned even if it still has another title's icons, so a title that
     * really shares its icons can't block a scan. The scan compares two workers' answers anyway.
     *
     * @param array{npLanguage: string, npServiceName?: string} $query
     * @return array<string, mixed>
     */
    private function fetchTrophyGroups(object $client, string $npCommunicationId, string $path, array $query): array
    {
        $attempt = 1;

        while (true) {
            $requestResult = $this->executeLookupRequest($client, $path, null, $query);
            $response = $this->payloadInspector->normalize($requestResult['payload']);
            $this->payloadInspector->assertMatchesRequested($npCommunicationId, $response, 'trophyGroups');

            if (
                $attempt >= self::MAX_TROPHY_GROUP_ATTEMPTS
                || !$this->payloadInspector->hasOtherTitlesGroupIcons($npCommunicationId, $response)
            ) {
                return $response;
            }

            $attempt++;
            ($this->sleeper)(self::TROPHY_GROUP_RETRY_DELAY_SECONDS);
        }
    }

    private function resolvePreferredNpServiceName(string $npCommunicationId): ?NpServiceName
    {
        $query = $this->database->prepare(
            'SELECT platform FROM trophy_title WHERE np_communication_id = :np_communication_id LIMIT 1'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $platform = $query->fetchColumn();
        if ($platform === false) {
            return null;
        }

        $platforms = CommaSeparatedValues::parseUppercaseTrimmed((string) $platform);

        if ($platforms === []) {
            return null;
        }

        return NpServiceName::preferForPlatformLabels($platforms);
    }

    /**
     * @return array{id: int, np_communication_id: string, name: string}|null
     */
    private function fetchGameMetadata(int $gameId): ?array
    {
        $query = $this->database->prepare(
            'SELECT id, np_communication_id, name FROM trophy_title WHERE id = :id LIMIT 1'
        );
        $query->bindValue(':id', $gameId, PDO::PARAM_INT);
        $query->execute();

        $row = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'np_communication_id' => (string) $row['np_communication_id'],
            'name' => (string) $row['name'],
        ];
    }

    private function createAuthenticatedClient(): object
    {
        $client = $this->workerAuthenticator->authenticateWithNextAvailableWorker();

        return $this->trophyClientFactory === null ? $client : ($this->trophyClientFactory)($client);
    }

    /**
     * @param array{npLanguage: string, npServiceName?: string}|null $pinnedQuery
     * @return array{payload: mixed, query: array{npLanguage: string, npServiceName?: string}}
     */
    private function executeLookupRequest(
        object $client,
        string $path,
        ?NpServiceName $preferredNpServiceName = null,
        ?array $pinnedQuery = null
    ): array {
        if (!method_exists($client, 'get')) {
            throw new RuntimeException('The PlayStation client does not support trophy requests.');
        }

        $queryVariants = $pinnedQuery === null
            ? $this->buildLookupQueryVariants($preferredNpServiceName)
            : [$pinnedQuery];

        $lastException = null;

        foreach ($queryVariants as $query) {
            try {
                return [
                    'payload' => $client->get($path, $query, ['content-type' => 'application/json']),
                    'query' => $query,
                ];
            } catch (Throwable $exception) {
                $lastException = $exception;

                if (
                    $pinnedQuery !== null
                    || !PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName($exception)
                ) {
                    throw $exception;
                }
            }
        }

        if ($lastException instanceof Throwable) {
            throw $lastException;
        }

        throw new RuntimeException('Unable to retrieve trophy data from PlayStation Network.');
    }

    /**
     * @return list<array{npLanguage: string, npServiceName?: string}>
     */
    private function buildLookupQueryVariants(?NpServiceName $preferredNpServiceName): array
    {
        $queryVariants = [];

        foreach ([$preferredNpServiceName, NpServiceName::Trophy, NpServiceName::Trophy2, null] as $npServiceName) {
            $variant = ['npLanguage' => 'en-US'];
            if ($npServiceName !== null) {
                $variant['npServiceName'] = $npServiceName->value;
            }

            if (!in_array($variant, $queryVariants, true)) {
                $queryVariants[] = $variant;
            }
        }

        return $queryVariants;
    }

    /**
     * @param list<array{npLanguage: string, npServiceName?: string}> $queryVariants
     * @param array{npLanguage: string, npServiceName?: string} $winningQuery
     * @return array{npLanguage: string, npServiceName?: string}|null
     */
    private function resolveAlternateQueryVariant(array $queryVariants, array $winningQuery): ?array
    {
        return array_find(
            $queryVariants,
            static fn (array $queryVariant): bool => $queryVariant !== $winningQuery
        );
    }
}
