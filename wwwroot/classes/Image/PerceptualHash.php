<?php

declare(strict_types=1);

namespace PSN100\Image;

use GdImage;

/**
 * A hash that stays almost the same when a picture is resized or saved in another format, so that an avatar is
 * recognised under a new address.
 *
 * Its 38 hexadecimal digits tell between which of 8 x 8 points the picture gets darker (16 digits) and more
 * opaque (16 digits), followed by the average colour (6 digits).
 */
final readonly class PerceptualHash
{
    private const int LENGTH = 38;

    private const int COLOUR_LENGTH = 6;

    private const int COLUMNS = 8;

    private const int ROWS = 8;

    /** Part of the stored hashes since the beginning, although only 64 points are added up. */
    private const int COLOUR_DIVISOR = 72;

    /**
     * @return string|null Null when the contents are not a picture that GD can read.
     */
    #[\NoDiscard]
    public static function calculate(string $contents): ?string
    {
        $image = GdDecoder::decode($contents);

        if ($image === null) {
            return null;
        }

        $sample = self::scaleDown($image);
        $darker = '';
        $moreOpaque = '';
        $red = 0;
        $green = 0;
        $blue = 0;

        for ($y = 0; $y < self::ROWS; $y++) {
            for ($x = 0; $x < self::COLUMNS; $x++) {
                $left = self::readPoint($sample, $x, $y);
                $right = self::readPoint($sample, $x + 1, $y);

                $darker .= self::luminance($left) > self::luminance($right) ? '1' : '0';
                $moreOpaque .= $left['alpha'] > $right['alpha'] ? '1' : '0';
                $red += $left['red'];
                $green += $left['green'];
                $blue += $left['blue'];
            }
        }

        return self::toHexadecimal($darker) . self::toHexadecimal($moreOpaque) . sprintf(
            '%02x%02x%02x',
            intdiv($red, self::COLOUR_DIVISOR),
            intdiv($green, self::COLOUR_DIVISOR),
            intdiv($blue, self::COLOUR_DIVISOR),
        );
    }

    /**
     * How much two hashes differ. The colour counts double, because otherwise the same picture in two colours
     * would pass as one.
     *
     * @return int The number of different bits, or PHP_INT_MAX when one of them is another kind of hash.
     */
    #[\NoDiscard]
    public static function distance(string $first, string $second): int
    {
        if (strlen($first) !== self::LENGTH || strlen($second) !== self::LENGTH) {
            return PHP_INT_MAX;
        }

        $distance = 0;

        for ($index = 0; $index < self::LENGTH; $index++) {
            $bits = substr_count(decbin((int) hexdec($first[$index]) ^ (int) hexdec($second[$index])), '1');
            $distance += $index < self::LENGTH - self::COLOUR_LENGTH ? $bits : 2 * $bits;
        }

        return $distance;
    }

    /**
     * One column more than the hash has, because every point is compared with the next one.
     */
    private static function scaleDown(GdImage $image): GdImage
    {
        $sample = imagecreatetruecolor(self::COLUMNS + 1, self::ROWS);
        imagealphablending($sample, false);
        imagecopyresampled(
            $sample,
            $image,
            0,
            0,
            0,
            0,
            self::COLUMNS + 1,
            self::ROWS,
            imagesx($image),
            imagesy($image),
        );

        return $sample;
    }

    /**
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    private static function readPoint(GdImage $image, int $x, int $y): array
    {
        $colour = (int) imagecolorat($image, $x, $y);

        return [
            'red' => ($colour >> 16) & 0xFF,
            'green' => ($colour >> 8) & 0xFF,
            'blue' => $colour & 0xFF,
            'alpha' => $colour >> 24,
        ];
    }

    /**
     * @param array{red: int, green: int, blue: int, alpha: int} $point
     */
    private static function luminance(array $point): float
    {
        return $point['red'] * 0.299 + $point['green'] * 0.587 + $point['blue'] * 0.114;
    }

    private static function toHexadecimal(string $bits): string
    {
        return implode('', array_map(
            static fn (string $fourBits): string => dechex((int) bindec($fourBits)),
            str_split($bits, 4),
        ));
    }
}
