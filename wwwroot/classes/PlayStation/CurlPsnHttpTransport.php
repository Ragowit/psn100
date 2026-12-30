<?php

declare(strict_types=1);

namespace PSN100\PlayStation;

use CurlHandle;
use InvalidArgumentException;

/**
 * Sends requests over one cURL handle, which keeps the connection to Sony open between requests.
 *
 * Redirects are only followed when asked for. The API has none, and pictures are the only thing that is
 * requested without an access token.
 */
final class CurlPsnHttpTransport implements PsnHttpTransport
{
    private const int CONNECT_TIMEOUT_SECONDS = 15;

    /** For the whole request. Generous, so large trophy lists still finish. */
    private const int REQUEST_TIMEOUT_SECONDS = 120;

    private ?CurlHandle $handle = null;

    public function __construct(
        private readonly int $connectTimeoutSeconds = self::CONNECT_TIMEOUT_SECONDS,
        private readonly int $timeoutSeconds = self::REQUEST_TIMEOUT_SECONDS,
        private readonly int $maxRedirects = 0,
    ) {
    }

    #[\Override]
    public function get(string $url, #[\SensitiveParameter] array $headers): PsnHttpResponse
    {
        return $this->send($url, $headers, [CURLOPT_HTTPGET => true]);
    }

    #[\Override]
    public function post(
        string $url,
        #[\SensitiveParameter] array $headers,
        #[\SensitiveParameter] array $form,
    ): PsnHttpResponse {
        // A string is sent as application/x-www-form-urlencoded.
        return $this->send($url, $headers, [CURLOPT_POSTFIELDS => http_build_query($form)]);
    }

    /**
     * @param array<string, string> $headers
     * @param array<int, bool|string> $methodOptions
     */
    private function send(
        string $url,
        #[\SensitiveParameter] array $headers,
        #[\SensitiveParameter] array $methodOptions,
    ): PsnHttpResponse {
        $handle = $this->handle ??= $this->createHandle();
        $responseHeaders = [];

        if ($url === '') {
            throw new InvalidArgumentException('The address must not be empty.');
        }

        curl_setopt_array($handle, $methodOptions + [
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => array_map(
                static fn (string $name, string $value): string => $name . ': ' . $value,
                array_keys($headers),
                array_values($headers),
            ),
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$responseHeaders): int {
                if (str_starts_with($line, 'HTTP/')) {
                    // A new header block, e.g. after "100 Continue".
                    $responseHeaders = [];
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $name = $name |> trim(...) |> strtolower(...);
                    $value = trim($value);
                    $responseHeaders[$name] = isset($responseHeaders[$name])
                        ? $responseHeaders[$name] . ', ' . $value
                        : $value;
                }

                return strlen($line);
            },
        ]);

        $body = curl_exec($handle);

        if (!is_string($body)) {
            throw new PsnConnectionException(
                sprintf('PlayStation API request failed: %s', curl_error($handle)),
                curl_errno($handle) === CURLE_OPERATION_TIMEDOUT,
            );
        }

        return new PsnHttpResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseHeaders, $body);
    }

    private function createHandle(): CurlHandle
    {
        $handle = curl_init();

        if ($handle === false) {
            throw new PsnConnectionException('Unable to initialise cURL.');
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $this->maxRedirects > 0,
            CURLOPT_MAXREDIRS => $this->maxRedirects,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_REDIR_PROTOCOLS_STR => 'http,https',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            // Ask for a compressed answer. Trophy lists shrink to a fraction of their size.
            CURLOPT_ENCODING => '',
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
        ]);

        return $handle;
    }
}
