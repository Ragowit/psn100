<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use Generator;
use InvalidArgumentException;

/**
 * Reads trophies and profiles from Sony, with the access token of a PsnLogin.
 *
 * Every failure is a PsnException: PsnApiException for an error status, PsnConnectionException
 * when no response arrived and PsnInvalidResponseException for an unusable one. Short outages
 * are retried here; anything longer is left to the caller's own waiting and retrying.
 */
final class PsnClient
{
    public const string TROPHY_URL = self::API_URL . 'trophy/v1/';

    private const string API_URL = 'https://m.np.playstation.com/api/';

    /** The only address that finds a profile by its online ID. */
    private const string LEGACY_PROFILE_URL = 'https://us-prof.np.community.playstation.net/userProfile/v1/users/';

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private const string LANGUAGE = 'en-US';

    /** The PlayStation app that the access token is issued to. Used for the login as well. */
    public const array HEADERS = [
        'User-Agent' => 'PlayStation/21090100 CFNetwork/1126 Darwin/19.5.0',
        'Accept-Language' => self::LANGUAGE,
    ];

    /** Seconds to wait before the second and the third attempt. */
    private const array RETRY_DELAYS = [2, 5];

    /** Longest wait that Sony may ask for. If it is longer, the caller has to decide. */
    private const int DEFAULT_MAX_WAIT_SECONDS = 30;

    private const int TITLES_PER_PAGE = 800;

    /** A title takes two requests, so both can be described afterwards. */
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

    #[\NoDiscard]
    public static function fromLogin(
        PsnLogin $login,
        ?PsnHttpTransport $transport = null,
        \Closure $sleeper = self::DEFAULT_SLEEPER,
        int $maxWaitSeconds = self::DEFAULT_MAX_WAIT_SECONDS,
    ): self {
        return new self(
            $login->accessToken(),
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
     * A title with its groups. Its trophies are in titleTrophies(), see PsnTitle.
     *
     * @return array<array-key, mixed> Sony's answer.
     */
    public function titleGroups(string $npCommunicationId, string $npServiceName): array
    {
        return $this->getTitle($npCommunicationId, 'trophyGroups', $npServiceName);
    }

    /**
     * Every trophy of a title, whatever group the trophies belong to.
     *
     * @return array<array-key, mixed> Sony's answer.
     */
    public function titleTrophies(string $npCommunicationId, string $npServiceName): array
    {
        return $this->getTitle($npCommunicationId, 'trophyGroups/all/trophies', $npServiceName);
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

    public function userProfile(string $accountId): UserProfile
    {
        $url = self::API_URL . 'userProfile/v1/internal/users/' . rawurlencode($accountId) . '/profiles';

        return UserProfile::fromPayload($accountId, new PsnPayload($this->get($url)));
    }

    /**
     * Finds the account behind an online ID, also when the player has changed it since.
     *
     * @return array<array-key, mixed> Sony's answer, with the account under "profile".
     * @throws PsnNotFoundException When nobody has or had the online ID.
     */
    public function profileByOnlineId(string $onlineId): array
    {
        return $this->get(
            self::LEGACY_PROFILE_URL . rawurlencode($onlineId) . '/profile2',
            ['fields' => 'accountId,onlineId,currentOnlineId,npId'],
        );
    }

    /**
     * @param string $url An address at Sony's API. The access token is never sent anywhere else.
     * @param array<string, string|int> $query
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    public function get(string $url, array $query = [], array $headers = []): array
    {
        if (!str_starts_with($url, self::API_URL) && !str_starts_with($url, self::LEGACY_PROFILE_URL)) {
            throw new InvalidArgumentException("Only Sony's API can be requested.");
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
     * @return array<array-key, mixed>
     */
    private function getTitle(string $npCommunicationId, string $path, string $npServiceName): array
    {
        return $this->get(
            self::TROPHY_URL . 'npCommunicationIds/' . rawurlencode($npCommunicationId) . '/' . $path,
            ['npLanguage' => self::LANGUAGE, 'npServiceName' => $npServiceName],
        );
    }

    /**
     * @param array<string, string> $headers
     * @return array<array-key, mixed>
     */
    private function send(string $url, #[\SensitiveParameter] array $headers): array
    {
        $response = $this->transport->get($url, $headers);
        $this->remember($url, $response);

        return $response->decode($url);
    }

    private function remember(string $url, PsnHttpResponse $response): void
    {
        $path = str_replace([self::TROPHY_URL, self::API_URL], '', (string) strtok($url, '?'));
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
        return self::TROPHY_URL . 'users/' . rawurlencode($accountId);
    }
}
