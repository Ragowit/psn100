<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class CurlIgdbHttpTransport implements IgdbHttpTransport
{
    public function __construct(
        private int $connectTimeoutSeconds = 10,
        private int $timeoutSeconds = 30,
    ) {
    }

    public function post(string $url, array $headers, string $body): IgdbHttpResponse
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new IgdbApiException('Unable to initialise cURL.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_USERAGENT => 'psn100.net IGDB sync',
        ]);

        $responseBody = curl_exec($handle);
        if (!is_string($responseBody)) {
            throw new IgdbApiException('IGDB request failed: ' . curl_error($handle));
        }

        return new IgdbHttpResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $responseBody);
    }
}
