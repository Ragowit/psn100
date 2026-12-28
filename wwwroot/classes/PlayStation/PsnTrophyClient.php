<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use Generator;
use InvalidArgumentException;
use JsonException;
use Tustin\PlayStation\Client;

/**
 * Talks to Sony's trophy endpoints. tustin/psn-php still handles login, profiles and search.
 *
 * Every failure is an exception: PsnApiException for an error status, PsnConnectionException
 * when no response arrived and PsnInvalidResponseException for an unusable one. Short outages
 * are retried here; anything longer is left to the caller's own waiting and retrying.
 */
final class PsnTrophyClient
{
    public const string BASE_URL = 'https://m.np.playstation.com/api/trophy/v1/';

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    /** Same identity as psn-php uses, because the access token was issued to it. */
    private const array HEADERS = [
        'User-Agent' => 'PlayStation/21090100 CFNetwork/1126 Darwin/19.5.0',
        'Accept-Language' => 'en-US',
    ];

    /** Seconds to wait before the second and the third attempt. */
    private const array RETRY_DELAYS = [2, 5];

    /** Longest wait that Sony may ask for. If it is longer, the caller has to decide. */
    private const int DEFAULT_MAX_WAIT_SECONDS = 30;

    private const int TITLES_PER_PAGE = 800;

    /** A title lookup takes two requests, so both can be described afterwards. */
    private const int REMEMBERED_RESPONSES = 2;

    /** @var list<array{path: string, response: PsnHttpResponse}> */
    private array $recentResponses = [];

    public function __construct(
        #[\SensitiveParameter] private readonly string $accessToken,
        private readonly PsnHttpTransport $transport = new CurlPsnHttpTransport(),
        private readonly \Closure $sleeper = self::DEFAULT_SLEEPER,
        private readonly int $maxWaitSeconds = self::DEFAULT_MAX_WAIT_SECONDS,
    ) {
    }

    /**
     * @param Client $client A client that has logged in.
     */
    #[\NoDiscard]
    public static function fromLogin(
        object $client,
        ?PsnHttpTransport $transport = null,
        \Closure $sleeper = self::DEFAULT_SLEEPER,
        int $maxWaitSeconds = self::DEFAULT_MAX_WAIT_SECONDS,
    ): self {
        return new self(
            $client->getAccessToken()->getToken(),
            $transport ?? new CurlPsnHttpTransport(),
            $sleeper,
            $maxWaitSeconds,
        );
    }

    #[\NoDiscard]
    public function user(string $accountId, string $onlineId = ''): TrophyUser
    {
        return new TrophyUser($this, $accountId, $onlineId);
    }

    public function trophySummary(string $accountId): TrophySummary
    {
        return TrophySummary::fromPayload(new PsnPayload($this->get($this->userUrl($accountId) . '/trophySummary')));
    }

    /**
     * Fetches a new page only when the caller gets that far.
     *
     * @return Generator<int, UserTrophyTitle>
     */
    public function trophyTitles(string $accountId): Generator
    {
        $offset = 0;

        do {
            $page = new PsnPayload($this->get(
                $this->userUrl($accountId) . '/trophyTitles',
                ['limit' => self::TITLES_PER_PAGE, 'offset' => $offset],
            ));
            $response = $this->lastResponse();
            $titles = $page->requiredObjects('trophyTitles');
            $totalItemCount = $page->requiredInt('totalItemCount');
            $nextOffset = $page->nullableInt('nextOffset') ?? $offset + self::TITLES_PER_PAGE;

            foreach ($titles as $title) {
                yield UserTrophyTitle::fromPayload($this, $accountId, $title, $response);
            }

            $hasNextPage = $titles !== [] && $nextOffset > $offset && $nextOffset < $totalItemCount;
            $offset = $nextOffset;
        } while ($hasNextPage);
    }

    /**
     * The player's progress on every trophy of a title, whatever group the trophies belong to.
     *
     * @return list<UserTrophy>
     */
    public function userTrophies(string $accountId, string $npCommunicationId, string $npServiceName): array
    {
        $payload = new PsnPayload($this->get(
            sprintf(
                '%s/npCommunicationIds/%s/trophyGroups/all/trophies',
                $this->userUrl($accountId),
                rawurlencode($npCommunicationId),
            ),
            ['npServiceName' => $npServiceName],
        ));

        return array_map(UserTrophy::fromPayload(...), $payload->requiredObjects('trophies'));
    }

    /**
     * @param string $url An address below BASE_URL. The access token is never sent anywhere else.
     * @param array<string, string|int> $query
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    public function get(string $url, array $query = [], array $headers = []): array
    {
        if (!str_starts_with($url, self::BASE_URL)) {
            throw new InvalidArgumentException('Only trophy endpoints can be requested.');
        }

        $fullUrl = $query === [] ? $url : $url . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        $headers = [...self::HEADERS, ...$headers, 'Authorization' => 'Bearer ' . $this->accessToken];

        foreach (self::RETRY_DELAYS as $delay) {
            try {
                return $this->send($fullUrl, $headers);
            } catch (PsnConnectionException $exception) {
                // A timeout has already taken minutes.
                if ($exception->timedOut) {
                    throw $exception;
                }
            } catch (PsnInvalidResponseException) {
                // Retried below, like a server error.
            } catch (PsnApiException $exception) {
                $delay = $this->retryDelay($exception->response, $delay) ?? throw $exception;
            }

            ($this->sleeper)($delay);
        }

        return $this->send($fullUrl, $headers);
    }

    /**
     * Describes the latest responses for the log, when their content turned out to be wrong.
     */
    #[\NoDiscard]
    public function describeRecentResponses(): string
    {
        return implode(' | ', array_map(
            static fn (array $recent): string => $recent['path'] . ': ' . $recent['response']->describeHeaders(),
            $this->recentResponses,
        ));
    }

    /**
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    private function send(string $url, #[\SensitiveParameter] array $headers): array
    {
        $response = $this->transport->get($url, $headers);
        $this->remember($url, $response);

        if (!$response->isSuccessful()) {
            throw PsnApiException::fromResponse($url, $response);
        }

        try {
            $payload = json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            // Not chained: PsnHttpExceptionClassifier would take the JSON error code for an HTTP status.
            throw new PsnInvalidResponseException(
                'PlayStation API response is not valid JSON: ' . $exception->getMessage(),
            );
        }

        if (!is_array($payload)) {
            throw new PsnInvalidResponseException('PlayStation API response is not a JSON object.');
        }

        return $payload;
    }

    private function remember(string $url, PsnHttpResponse $response): void
    {
        $path = substr((string) strtok($url, '?'), strlen(self::BASE_URL));
        $this->recentResponses = array_slice(
            [...$this->recentResponses, ['path' => $path, 'response' => $response->withoutBody()]],
            -self::REMEMBERED_RESPONSES,
        );
    }

    private function lastResponse(): ?PsnHttpResponse
    {
        return array_last($this->recentResponses)['response'] ?? null;
    }

    /**
     * @return int|null Null when another attempt right away is pointless.
     */
    private function retryDelay(PsnHttpResponse $response, int $defaultDelay): ?int
    {
        if ($response->statusCode !== 429 && $response->statusCode < 500) {
            return null;
        }

        $retryAt = $this->nextRequestTime($response);

        if ($retryAt === null) {
            return $defaultDelay;
        }

        $delay = max($defaultDelay, $retryAt - time());

        return $delay <= $this->maxWaitSeconds ? $delay : null;
    }

    /**
     * @return int|null The Unix time from which Sony accepts requests again, when it says so.
     */
    private function nextRequestTime(PsnHttpResponse $response): ?int
    {
        // Sent when the rate limit is reached, according to the unofficial documentation:
        // https://andshrew.github.io/PlayStation-Trophies/#/APIv2?id=api-rate-limit
        $nextAvailable = $response->headers['x-ratelimit-next-available'] ?? '';

        if (ctype_digit($nextAvailable)) {
            return (int) $nextAvailable;
        }

        $retryAfter = $response->headers['retry-after'] ?? '';

        if (ctype_digit($retryAfter)) {
            return time() + (int) $retryAfter;
        }

        // Retry-After can also be a date.
        $retryAt = $retryAfter === '' ? false : strtotime($retryAfter);

        return $retryAt === false ? null : $retryAt;
    }

    private function userUrl(string $accountId): string
    {
        return self::BASE_URL . 'users/' . rawurlencode($accountId);
    }
}
