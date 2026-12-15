<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * How an image file is encoded, ranked by how much of the original artwork it preserves.
 *
 * PSN serves artwork through Akamai Image Manager, which sometimes returns an optimised
 * derivative (palette PNG or JPEG) instead of the original truecolour PNG for the very
 * same URL. Lossless encodings are always preferred over lossy derivatives.
 */
enum PsnImageEncoding: string
{
    case Png = 'png';
    case PngPalette = 'png8';
    case Webp = 'webp';
    case Avif = 'avif';
    case Jpeg = 'jpeg';
    case Other = 'other';

    private const int PNG_COLOR_TYPE_OFFSET = 25;
    private const int PNG_COLOR_TYPE_PALETTE = 3;

    public static function detect(string $contents): self
    {
        if (str_starts_with($contents, "\x89PNG\r\n\x1a\n")) {
            if (
                strlen($contents) > self::PNG_COLOR_TYPE_OFFSET
                && ord($contents[self::PNG_COLOR_TYPE_OFFSET]) === self::PNG_COLOR_TYPE_PALETTE
            ) {
                return self::PngPalette;
            }

            return self::Png;
        }

        if (str_starts_with($contents, "\xFF\xD8\xFF")) {
            return self::Jpeg;
        }

        if (str_starts_with($contents, 'RIFF') && substr($contents, 8, 4) === 'WEBP') {
            return self::Webp;
        }

        if (substr($contents, 4, 8) === 'ftypavif') {
            return self::Avif;
        }

        return self::Other;
    }

    /**
     * Higher is better. Truecolour PNG is the untouched original; everything else is a
     * quantised or lossy derivative.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Png => 50,
            self::PngPalette => 40,
            self::Webp => 30,
            self::Avif => 20,
            self::Jpeg => 10,
            self::Other => 0,
        };
    }

    /**
     * For lossy encodings a larger file usually means a higher quality setting.
     */
    public function isLossy(): bool
    {
        return $this !== self::Png;
    }
}
