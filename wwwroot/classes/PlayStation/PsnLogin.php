<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use LogicException;

/**
 * Logs in to Sony the way the PlayStation app does. PsnClient::fromLogin() takes over from there.
 *
 * Nothing is retried here, because an authorization code works only once. The callers try the
 * next worker, or the same one again later. Failures are the same exceptions as in PsnClient,
 * plus PsnLoginRejectedException for an NPSSO that Sony does not accept.
 */
final class PsnLogin
{
    private const string AUTHORIZE_URL = 'https://ca.account.sony.com/api/authz/v3/oauth/authorize';
    private const string TOKEN_URL = 'https://ca.account.sony.com/api/authz/v3/oauth/token';

    /**
     * Identifies the PlayStation app, not us. Every copy of the app has the same values, and they are
     * published at https://andshrew.github.io/PlayStation-Trophies/#/APIv2, so they are no secret.
     */
    private const string CLIENT_ID = '09515159-7237-4370-9b40-3806e67c0891';
    private const string CLIENT_PASSWORD = 'ucPjka5tntB2KqsP';
    private const string REDIRECT_URI = 'com.scee.psxandroid.scecompcall://redirect';
    private const string SCOPE = 'psn:mobile.v2.core psn:clientapp';

    private ?string $accessToken = null;
    private string $refreshToken = '';
    private int $freshUntil = 0;

    public function __construct(private readonly PsnHttpTransport $transport = new CurlPsnHttpTransport())
    {
    }

    /**
     * @param string $npsso The cookie that Sony's website sets for a signed-in account.
     */
    public function loginWithNpsso(#[\SensitiveParameter] string $npsso): void
    {
        $this->requestTokens([
            'grant_type' => 'authorization_code',
            'code' => $this->requestAuthorizationCode($npsso),
            'redirect_uri' => self::REDIRECT_URI,
            'token_format' => 'jwt',
        ]);
    }

    public function loginWithRefreshToken(#[\SensitiveParameter] string $refreshToken): void
    {
        $this->requestTokens([
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'scope' => self::SCOPE,
            'token_format' => 'jwt',
        ]);
    }

    #[\NoDiscard]
    public function accessToken(): string
    {
        return $this->accessToken ?? throw new LogicException('Log in first.');
    }

    /**
     * @return string The token for the next login. Empty when Sony did not send one.
     */
    #[\NoDiscard]
    public function refreshToken(): string
    {
        return $this->refreshToken;
    }

    /**
     * Whether the login can be used for something new. That is during the first half of the access token's life. The
     * second half is left for what was begun in the first, because a scan can take long.
     */
    #[\NoDiscard]
    public function isFresh(): bool
    {
        return time() < $this->freshUntil;
    }

    private function requestAuthorizationCode(#[\SensitiveParameter] string $npsso): string
    {
        $url = self::AUTHORIZE_URL . '?' . http_build_query([
            'access_type' => 'offline',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => self::REDIRECT_URI,
            'response_type' => 'code',
            'scope' => self::SCOPE,
        ], '', '&', PHP_QUERY_RFC3986);
        $response = $this->transport->get(
            $url,
            [...PsnClient::HEADERS, 'Cookie' => 'npsso=' . rawurlencode($npsso)],
        );

        if ($response->statusCode >= 400) {
            throw PsnApiException::fromResponse($url, $response);
        }

        // Sony redirects to the app with the code, or with an error when the NPSSO is not accepted.
        parse_str((string) parse_url($response->headers['location'] ?? '', PHP_URL_QUERY), $parameters);
        $code = $parameters['code'] ?? '';

        return is_string($code) && $code !== ''
            ? $code
            : throw new PsnLoginRejectedException('Sony did not accept the NPSSO.');
    }

    /**
     * @param array<string, string> $form
     */
    private function requestTokens(#[\SensitiveParameter] array $form): void
    {
        $response = $this->transport->post(
            self::TOKEN_URL,
            [
                ...PsnClient::HEADERS,
                'Authorization' => 'Basic ' . base64_encode(self::CLIENT_ID . ':' . self::CLIENT_PASSWORD),
            ],
            $form,
        );
        $tokens = new PsnPayload($response->decode(self::TOKEN_URL));

        $this->accessToken = $tokens->requiredString('access_token');
        $this->refreshToken = $tokens->string('refresh_token');
        $this->freshUntil = time() + intdiv((int) $tokens->string('expires_in'), 2);
    }
}
