<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * The answer to a request for a thumbnail.
 */
final readonly class ThumbnailResponse
{
    private const string PATH = '#^/thumbnail/((?:avatar|group|title|trophy)/[0-9a-z]+\.[a-z]+)$#D';

    /**
     * @param array<string, string> $headers
     */
    private function __construct(
        public int $statusCode,
        public array $headers = [],
        public string $contents = '',
    ) {
    }

    /**
     * @return ?self null when the request is for something else
     */
    #[\NoDiscard]
    public static function to(string $requestUri, ImageDirectory $images = new ImageDirectory()): ?self
    {
        if (!str_starts_with($requestUri, Thumbnail::FOLDER)) {
            return null;
        }

        $contents = preg_match(self::PATH, $requestUri, $matches) === 1 ? $images->read($matches[1]) : null;

        if ($contents === null) {
            return new self(404);
        }

        $thumbnail = Thumbnail::create($contents);

        if ($thumbnail === null) {
            return new self(302, ['Location' => "/img/{$matches[1]}"]);
        }

        return new self(200, [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            // For a year, since another picture gets another name.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ], $thumbnail);
    }

    public function send(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        echo $this->contents;
    }
}
