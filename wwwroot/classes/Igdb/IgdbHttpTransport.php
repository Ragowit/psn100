<?php

declare(strict_types=1);

namespace PSN100\Igdb;

interface IgdbHttpTransport
{
    /**
     * Sends a POST request and returns the response, whatever its status code.
     *
     * @param array<string, string> $headers
     * @throws IgdbApiException when no response arrives (DNS, TLS, timeout).
     */
    public function post(string $url, array $headers, string $body): IgdbHttpResponse;
}
