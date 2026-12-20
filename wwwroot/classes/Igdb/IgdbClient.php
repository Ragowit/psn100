<?php

declare(strict_types=1);

namespace PSN100\Igdb;

use Closure;
use JsonException;

/**
 * Minimal IGDB v4 client.
 *
 * Handles the Twitch client-credentials token (cached in igdb_state until it
 * is about to expire), keeps below IGDB's limit of 4 requests per second and
 * retries a few times on HTTP 429. Other errors throw IgdbApiException so the
 * cron job can back off and try again.
 */
final class IgdbClient
{
    private const string TOKEN_URL = 'https://id.twitch.tv/oauth2/token';
    private const string API_URL = 'https://api.igdb.com/v4/';

    /** Seconds between requests; IGDB allows 4 per second. */
    private const float MIN_REQUEST_INTERVAL = 0.3;

    /** Renew the token this long before IGDB says it expires. */
    private const int TOKEN_EXPIRY_MARGIN_SECONDS = 3600;

    private const int MAX_RATE_LIMIT_RETRIES = 5;

    private float $lastRequestAt = 0.0;

    /** @var Closure(float): void */
    private readonly Closure $sleeper;

    /** @var Closure(): float */
    private readonly Closure $clock;

    /**
     * @param (Closure(float): void)|null $sleeper
     * @param (Closure(): float)|null $clock
     */
    public function __construct(
        private readonly IgdbConfig $config,
        private readonly IgdbHttpTransport $transport,
        private readonly IgdbStateRepository $state,
        ?Closure $sleeper = null,
        ?Closure $clock = null,
    ) {
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
        $this->clock = $clock ?? static fn(): float => microtime(true);
    }

    /**
     * Runs one Apicalypse query against an IGDB endpoint, e.g. "games".
     *
     * @return list<array<string, mixed>>
     */
    public function query(string $endpoint, string $body): array
    {
        if (preg_match('/^[a-z_]+$/', $endpoint) !== 1) {
            throw new IgdbApiException(sprintf('Invalid IGDB endpoint "%s".', $endpoint));
        }

        $tokenRenewed = false;
        $rateLimitRetries = 0;

        while (true) {
            $response = $this->send(self::API_URL . $endpoint, [
                'Client-ID' => $this->config->getClientId(),
                'Authorization' => 'Bearer ' . $this->getAccessToken(),
                'Accept' => 'application/json',
                'Content-Type' => 'text/plain',
            ], $body);

            if ($response->statusCode === 401 && !$tokenRenewed) {
                $this->state->delete(IgdbStateRepository::ACCESS_TOKEN);
                $tokenRenewed = true;
                continue;
            }

            if ($response->statusCode === 429 && $rateLimitRetries < self::MAX_RATE_LIMIT_RETRIES) {
                $rateLimitRetries++;
                ($this->sleeper)((float) $rateLimitRetries);
                continue;
            }

            if ($response->statusCode !== 200) {
                throw new IgdbApiException(sprintf(
                    'IGDB %s returned HTTP %d: %s',
                    $endpoint,
                    $response->statusCode,
                    mb_substr($response->body, 0, 300)
                ), $response->statusCode);
            }

            $rows = $this->decode($response->body);
            if (!array_is_list($rows)) {
                throw new IgdbApiException(sprintf('IGDB %s did not return a list.', $endpoint));
            }

            $result = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    throw new IgdbApiException(sprintf('IGDB %s returned a non-object row.', $endpoint));
                }

                /** @var array<string, mixed> $row */
                $result[] = $row;
            }

            return $result;
        }
    }

    private function getAccessToken(): string
    {
        $cached = $this->state->get(IgdbStateRepository::ACCESS_TOKEN);
        if ($cached !== null) {
            $data = $this->decodeOrNull($cached);
            if (
                is_array($data)
                && is_string($data['token'] ?? null)
                && is_int($data['expires_at'] ?? null)
                && $data['expires_at'] > (int) ($this->clock)()
            ) {
                return $data['token'];
            }
        }

        $response = $this->send(self::TOKEN_URL, [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Accept' => 'application/json',
        ], http_build_query([
            'client_id' => $this->config->getClientId(),
            'client_secret' => $this->config->getClientSecret(),
            'grant_type' => 'client_credentials',
        ]));

        if ($response->statusCode !== 200) {
            // Twitch's error body never contains the secret, but keep it short.
            throw new IgdbApiException(sprintf(
                'Twitch token request returned HTTP %d: %s',
                $response->statusCode,
                mb_substr($response->body, 0, 200)
            ));
        }

        $data = $this->decode($response->body);
        $token = $data['access_token'] ?? null;
        $expiresIn = $data['expires_in'] ?? null;
        if (!is_string($token) || $token === '' || !is_int($expiresIn)) {
            throw new IgdbApiException('Twitch token response is missing access_token or expires_in.');
        }

        $expiresAt = (int) ($this->clock)() + max(0, $expiresIn - self::TOKEN_EXPIRY_MARGIN_SECONDS);
        $this->state->set(
            IgdbStateRepository::ACCESS_TOKEN,
            json_encode(['token' => $token, 'expires_at' => $expiresAt], JSON_THROW_ON_ERROR)
        );

        return $token;
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $url, array $headers, string $body): IgdbHttpResponse
    {
        $elapsed = ($this->clock)() - $this->lastRequestAt;
        if ($elapsed < self::MIN_REQUEST_INTERVAL) {
            ($this->sleeper)(self::MIN_REQUEST_INTERVAL - $elapsed);
        }

        try {
            return $this->transport->post($url, $headers, $body);
        } finally {
            $this->lastRequestAt = ($this->clock)();
        }
    }

    /**
     * @return array<mixed>
     */
    private function decode(string $json): array
    {
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new IgdbApiException('Invalid JSON from IGDB/Twitch: ' . $exception->getMessage(), 0, $exception);
        }

        if (!is_array($data)) {
            throw new IgdbApiException('Unexpected JSON from IGDB/Twitch.');
        }

        return $data;
    }

    private function decodeOrNull(string $json): mixed
    {
        try {
            return json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }
    }
}
