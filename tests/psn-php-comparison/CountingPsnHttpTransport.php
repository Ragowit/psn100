<?php

declare(strict_types=1);

use PSN100\PlayStation\CurlPsnHttpTransport;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnHttpTransport;

/**
 * Counts the requests, and can send them to another server than Sony's.
 */
final class CountingPsnHttpTransport implements PsnHttpTransport
{
    public int $requests = 0;

    public ?PsnHttpResponse $lastResponse = null;

    public function __construct(
        private readonly string $replacementOrigin = '',
        private readonly PsnHttpTransport $transport = new CurlPsnHttpTransport(),
    ) {
    }

    #[\Override]
    public function get(string $url, array $headers): PsnHttpResponse
    {
        $this->requests++;

        return $this->lastResponse = $this->transport->get($this->replaceOrigin($url), $headers);
    }

    #[\Override]
    public function post(string $url, array $headers, string $body): PsnHttpResponse
    {
        $this->requests++;

        return $this->lastResponse = $this->transport->post($this->replaceOrigin($url), $headers, $body);
    }

    private function replaceOrigin(string $url): string
    {
        return $this->replacementOrigin === ''
            ? $url
            : (string) preg_replace('~^https://[^/]+~', $this->replacementOrigin, $url);
    }
}
