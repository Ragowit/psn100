<?php

declare(strict_types=1);

/**
 * Generates icon-like test artwork: smooth gradients, flat shapes and text.
 */
final class PsnImageTestArtwork
{
    public static function icon(int $width, int $height, bool $withBadge = false, bool $transparentCorners = false): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $red = (int) (128 + 90 * sin($x / ($width / 14)));
                $green = (int) (128 + 90 * cos($y / ($height / 18)));
                $blue = (int) (128 + 70 * sin(($x + $y) / ($width / 10)));
                $alpha = 0;
                if ($transparentCorners) {
                    $dx = $x - $width / 2;
                    $dy = $y - $height / 2;
                    $alpha = ($dx * $dx + $dy * $dy) > ($width / 2.1) ** 2 ? 127 : 0;
                }
                imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $red, $green, $blue, $alpha));
            }
        }

        imagealphablending($image, true);
        $scale = intdiv($width, 240) ?: 1;
        imagefilledellipse($image, intdiv($width, 2), intdiv($height, 2), intdiv($width, 3), intdiv($height, 3), imagecolorallocate($image, 30, 60, 160));
        imagestring($image, 5, 10 * $scale, 10 * $scale, 'TROPHY', imagecolorallocate($image, 255, 255, 255));

        if ($withBadge) {
            imagefilledrectangle($image, $width - 40, $height - 40, $width - 16, $height - 16, imagecolorallocate($image, 250, 210, 20));
        }

        return $image;
    }

    /**
     * Icon made of a few flat colours, like most series and tier icons.
     *
     * @param array{int, int, int} $emblem
     */
    public static function flatIcon(
        int $width,
        int $height,
        string $label = 'TROPHY',
        array $emblem = [30, 60, 160],
        int $emblemDivisor = 2,
    ): \GdImage {
        $image = imagecreatetruecolor($width, $height);
        $bands = [[60, 20, 90], [90, 30, 120], [120, 40, 150]];
        foreach ($bands as $index => [$red, $green, $blue]) {
            $top = intdiv($height * $index, count($bands));
            $bottom = intdiv($height * ($index + 1), count($bands)) - 1;
            imagefilledrectangle($image, 0, $top, $width - 1, $bottom, imagecolorallocate($image, $red, $green, $blue));
        }

        imagefilledellipse(
            $image,
            intdiv($width, 2),
            intdiv($height, 2),
            intdiv($width, $emblemDivisor),
            intdiv($height, $emblemDivisor),
            imagecolorallocate($image, $emblem[0], $emblem[1], $emblem[2]),
        );
        imagestring($image, 5, intdiv($width, 2) - 28, $height - 30, $label, imagecolorallocate($image, 255, 255, 255));

        return $image;
    }

    public static function flattenOnWhite(\GdImage $image): \GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    public static function png(\GdImage $image): string
    {
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    public static function palettePng(\GdImage $image): string
    {
        $copy = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imagetruecolortopalette($copy, false, 256);

        return self::png($copy);
    }

    public static function jpeg(\GdImage $image, int $quality): string
    {
        ob_start();
        imagejpeg($image, null, $quality);

        return (string) ob_get_clean();
    }

    public static function webp(\GdImage $image): string
    {
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }
}
