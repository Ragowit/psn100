<?php

declare(strict_types=1);

namespace PSN100\Image;

use GdImage;

final readonly class GdDecoder
{
    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /**
     * @return GdImage|null Null when the contents are not a picture that GD can read.
     */
    #[\NoDiscard]
    public static function decode(string $contents): ?GdImage
    {
        if (str_starts_with($contents, self::PNG_SIGNATURE)) {
            $contents = self::removeUnusedChunks($contents);
        }

        // The @ hides the warning about contents that aren't a picture.
        return @imagecreatefromstring($contents) ?: null;
    }

    /**
     * Many pictures have an old colour profile. GD doesn't use it, but libpng writes a warning about it in the web
     * server's log, and that can't be hidden.
     *
     * @return string the PNG with the chunks that are necessary, whose names are in capitals, and the transparency
     */
    private static function removeUnusedChunks(string $png): string
    {
        $used = self::PNG_SIGNATURE;

        for ($offset = strlen($used); $offset < strlen($png); $offset += $length) {
            // The length of the chunk's contents comes first, then its name, the contents and a checksum.
            $length = (int) hexdec(bin2hex(substr($png, $offset, 4))) + 12;
            $name = substr($png, $offset + 4, 4);

            if (ctype_upper($name) || $name === 'tRNS') {
                $used .= substr($png, $offset, $length);
            }
        }

        return $used;
    }
}
