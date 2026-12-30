<?php

declare(strict_types=1);

namespace PSN100\Image;

use GdImage;

final readonly class GdDecoder
{
    /**
     * @return GdImage|null Null when the contents are not a picture that GD can read.
     */
    #[\NoDiscard]
    public static function decode(string $contents): ?GdImage
    {
        if ($contents === '') {
            return null;
        }

        // Without the @, GD warns about harmless things such as an old colour profile.
        $image = @imagecreatefromstring($contents);

        return $image === false ? null : $image;
    }
}
