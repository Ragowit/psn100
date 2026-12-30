<?php

declare(strict_types=1);

namespace PSN100\Image;

use PSN100\PlayStation\CurlPsnHttpTransport;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpTransport;

/**
 * Downloads pictures from Sony's servers. The connections stay open between the pictures.
 */
final readonly class ImageDownloader
{
    private const int MAX_ATTEMPTS = 2;

    private const int RETRY_DELAY_SECONDS = 3;

    private const int CONNECT_TIMEOUT_SECONDS = 15;

    private const int TIMEOUT_SECONDS = 60;

    private const int MAX_REDIRECTS = 5;

    /** Leaves out cURL's own Accept header. Sony's servers may choose the file format by it. */
    private const array HEADERS = ['Accept' => ''];

    private const \Closure DEFAULT_SLEEPER = sleep(...);

    private PsnHttpTransport $transport;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        ?PsnHttpTransport $transport = null,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
        $this->transport = $transport ?? new CurlPsnHttpTransport(
            self::CONNECT_TIMEOUT_SECONDS,
            self::TIMEOUT_SECONDS,
            self::MAX_REDIRECTS,
        );
    }

    /**
     * @return string|null The file's contents, or null when it can't be downloaded.
     */
    public function download(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                ($this->sleeper)(self::RETRY_DELAY_SECONDS);
            }

            try {
                $response = $this->transport->get($url, self::HEADERS);
            } catch (PsnConnectionException) {
                continue;
            }

            if ($response->isSuccessful() && $response->body !== '') {
                return $response->body;
            }

            if ($response->statusCode >= 400 && $response->statusCode < 500 && $response->statusCode !== 429) {
                // There is no such picture.
                return null;
            }
        }

        return null;
    }
}
