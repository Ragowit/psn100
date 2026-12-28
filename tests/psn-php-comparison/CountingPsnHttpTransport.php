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

        if ($this->replacementOrigin !== '') {
            $url = str_replace('https://m.np.playstation.com', $this->replacementOrigin, $url);
        }

        return $this->lastResponse = $this->transport->get($url, $headers);
    }
}
