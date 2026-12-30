<?php

declare(strict_types=1);

use PSN100\Image\PsnImageAnalyzer;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnHttpTransport;

require_once __DIR__ . '/PsnImageTestArtwork.php';

/**
 * Has a picture of its own for every address, and records what was asked for.
 */
final class FakePictureServer implements PsnHttpTransport
{
    /** @var list<string> */
    public array $urls = [];

    /** @var array<string, string|null> what to answer instead, by address; null when there is no picture */
    public array $contents = [];

    /** @var (Closure(): mixed)|null what else happens while a picture is downloaded */
    public ?Closure $onRequest = null;

    #[\Override]
    public function get(string $url, array $headers): PsnHttpResponse
    {
        $this->urls[] = $url;
        if ($this->onRequest !== null) {
            ($this->onRequest)();
        }

        $contents = array_key_exists($url, $this->contents) ? $this->contents[$url] : self::picture($url);

        return new PsnHttpResponse($contents === null ? 404 : 200, [], (string) $contents);
    }

    #[\Override]
    public function post(string $url, array $headers, array $form): PsnHttpResponse
    {
        throw new LogicException('Nothing is posted to get a picture.');
    }

    /**
     * @return list<string> the addresses since the last time
     */
    public function takeUrls(): array
    {
        $urls = $this->urls;
        $this->urls = [];

        return $urls;
    }

    public static function picture(string $text): string
    {
        $image = imagecreatetruecolor(16, 16);
        imagefill($image, 0, 0, crc32($text) & 0xFFFFFF);

        return PsnImageTestArtwork::png($image);
    }

    /**
     * @return string the name of the file that a picture is saved in
     */
    public static function filename(string $text): string
    {
        return new PsnImageAnalyzer()->fingerprint(self::picture($text))->pixelMd5 . '.png';
    }
}
