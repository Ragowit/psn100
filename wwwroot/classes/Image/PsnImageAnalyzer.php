<?php

declare(strict_types=1);

namespace PSN100\Image;

use GdImage;

/**
 * Fingerprints PSN artwork and decides whether two files show the same picture.
 *
 * "Same" means: identical width and height, and only the kind of small, evenly spread
 * differences that re-encoding (JPEG, palette quantisation) produces. A localised edit,
 * such as changed text or a new badge, makes at least one 16x16 block differ strongly
 * and is treated as a different image even when the overall error is small.
 */
final readonly class PsnImageAnalyzer
{
    public const int BLOCK_SIZE = 16;
    /** Window for the local colour check; also evaluated shifted by half a window. */
    public const int COLOR_WINDOW = 6;

    private const int GD_ALPHA_MAX = 127;

    /**
     * @return PsnImageFingerprint|null Null when the contents are not a picture.
     */
    public function fingerprint(string $contents): ?PsnImageFingerprint
    {
        $encoding = PsnImageEncoding::detect($contents);
        $image = $this->decode($contents);

        if ($image === null && $encoding === PsnImageEncoding::Other) {
            return null;
        }

        // A browser may be able to show a picture that GD can't read. Then the file has to do for the pixels.
        $hash = $image === null ? md5($contents) : self::hashPixels($image);

        return new PsnImageFingerprint($encoding, $hash, strlen($contents));
    }

    public function isSameImage(string $first, string $second): bool
    {
        if ($first === $second) {
            return $first !== '';
        }

        return $this->compare($first, $second)?->isSameImage() ?? false;
    }

    /**
     * Pixel-level comparison of two equally sized images. Returns null when either
     * image cannot be decoded or the dimensions differ.
     */
    public function compare(string $first, string $second): ?PsnImageComparison
    {
        $a = $this->decode($first);
        $b = $this->decode($second);
        if ($a === null || $b === null) {
            return null;
        }

        $width = imagesx($a);
        $height = imagesy($a);
        if ($width !== imagesx($b) || $height !== imagesy($b)) {
            return null;
        }

        $blockSize = self::BLOCK_SIZE;
        $blocksX = intdiv($width + $blockSize - 1, $blockSize);
        $blockCount = $blocksX * intdiv($height + $blockSize - 1, $blockSize);
        $blockPixels = array_fill(0, $blockCount, 0);
        $lumaOnBlack = array_fill(0, $blockCount, 0.0);
        $lumaOnWhite = array_fill(0, $blockCount, 0.0);
        $alphaDiff = array_fill(0, $blockCount, 0.0);
        $squaredOnBlack = 0.0;
        $squaredOnWhite = 0.0;
        $aHasAlpha = false;
        $bHasAlpha = false;

        // Signed mean colour difference per small window, per channel, on black and on
        // white. Lossy re-encoding keeps local averages; a changed digit or a recoloured
        // tier does not. Windows are laid out twice, the second set shifted by half a window.
        $window = self::COLOR_WINDOW;
        $shift = intdiv($window, 2);
        $windowsX = [0 => intdiv($width + $window - 1, $window), 1 => intdiv($width + $shift + $window - 1, $window)];
        $windowsY = [0 => intdiv($height + $window - 1, $window), 1 => intdiv($height + $shift + $window - 1, $window)];
        $colorSums = [
            0 => array_fill(0, $windowsX[0] * $windowsY[0] * 6, 0.0),
            1 => array_fill(0, $windowsX[1] * $windowsY[1] * 6, 0.0),
        ];
        $colorPixels = [
            0 => array_fill(0, $windowsX[0] * $windowsY[0], 0),
            1 => array_fill(0, $windowsX[1] * $windowsY[1], 0),
        ];

        for ($y = 0; $y < $height; $y++) {
            $rowBlock = intdiv($y, $blockSize) * $blocksX;

            for ($x = 0; $x < $width; $x++) {
                $ca = imagecolorat($a, $x, $y);
                $cb = imagecolorat($b, $x, $y);
                $block = $rowBlock + intdiv($x, $blockSize);

                $alphaA = (self::GD_ALPHA_MAX - (($ca >> 24) & 0x7F)) / self::GD_ALPHA_MAX;
                $alphaB = (self::GD_ALPHA_MAX - (($cb >> 24) & 0x7F)) / self::GD_ALPHA_MAX;
                $aHasAlpha = $aHasAlpha || $alphaA < 1.0;
                $bHasAlpha = $bHasAlpha || $alphaB < 1.0;

                // Composite both pixels on black and on white: a lossy derivative may have
                // been flattened onto either, and transparent pixels carry no colour.
                $dr = (($ca >> 16) & 0xFF) * $alphaA - (($cb >> 16) & 0xFF) * $alphaB;
                $dg = (($ca >> 8) & 0xFF) * $alphaA - (($cb >> 8) & 0xFF) * $alphaB;
                $db = ($ca & 0xFF) * $alphaA - ($cb & 0xFF) * $alphaB;
                $whiteOffset = 255 * ($alphaB - $alphaA);

                $squaredOnBlack += $dr * $dr + $dg * $dg + $db * $db;
                $wr = $dr + $whiteOffset;
                $wg = $dg + $whiteOffset;
                $wb = $db + $whiteOffset;
                $squaredOnWhite += $wr * $wr + $wg * $wg + $wb * $wb;

                $lumaOnBlack[$block] += abs(0.299 * $dr + 0.587 * $dg + 0.114 * $db);
                $lumaOnWhite[$block] += abs(0.299 * $wr + 0.587 * $wg + 0.114 * $wb);
                $alphaDiff[$block] += abs($alphaA - $alphaB) * 255;
                $blockPixels[$block]++;

                foreach ([0 => 0, 1 => $shift] as $layout => $offset) {
                    $cell = intdiv($y + $offset, $window) * $windowsX[$layout] + intdiv($x + $offset, $window);
                    $base = $cell * 6;
                    $colorSums[$layout][$base] += $dr;
                    $colorSums[$layout][$base + 1] += $dg;
                    $colorSums[$layout][$base + 2] += $db;
                    $colorSums[$layout][$base + 3] += $wr;
                    $colorSums[$layout][$base + 4] += $wg;
                    $colorSums[$layout][$base + 5] += $wb;
                    $colorPixels[$layout][$cell]++;
                }
            }
        }

        $samples = $width * $height * 3;
        [$localColorOnBlack, $localColorOnWhite] = self::maxWindowColorDifference(
            $colorSums,
            $colorPixels,
            intdiv($window * $window, 2),
        );

        return new PsnImageComparison(
            self::psnr($squaredOnBlack / $samples),
            self::psnr($squaredOnWhite / $samples),
            self::maxBlockAverage($lumaOnBlack, $blockPixels),
            self::maxBlockAverage($lumaOnWhite, $blockPixels),
            $aHasAlpha && $bHasAlpha ? self::maxBlockAverage($alphaDiff, $blockPixels) : null,
            $localColorOnBlack,
            $localColorOnWhite,
        );
    }

    /**
     * Largest absolute mean channel difference of any window that is at least half full.
     *
     * @param array<int, array<int, float>> $sums
     * @param array<int, array<int, int>> $pixels
     * @return array{float, float} On black, on white.
     */
    private static function maxWindowColorDifference(array $sums, array $pixels, int $minimumPixels): array
    {
        $onBlack = 0.0;
        $onWhite = 0.0;
        foreach ($pixels as $layout => $counts) {
            foreach ($counts as $cell => $count) {
                if ($count < $minimumPixels) {
                    continue;
                }

                $base = $cell * 6;
                $onBlack = max(
                    $onBlack,
                    abs($sums[$layout][$base]) / $count,
                    abs($sums[$layout][$base + 1]) / $count,
                    abs($sums[$layout][$base + 2]) / $count,
                );
                $onWhite = max(
                    $onWhite,
                    abs($sums[$layout][$base + 3]) / $count,
                    abs($sums[$layout][$base + 4]) / $count,
                    abs($sums[$layout][$base + 5]) / $count,
                );
            }
        }

        return [$onBlack, $onWhite];
    }

    private static function psnr(float $meanSquaredError): float
    {
        if ($meanSquaredError <= 0.0) {
            return INF;
        }

        return 10 * log10(255 * 255 / $meanSquaredError);
    }

    /**
     * @param array<int, float> $sums
     * @param array<int, int> $blockPixels
     */
    private static function maxBlockAverage(array $sums, array $blockPixels): float
    {
        $max = 0.0;
        foreach ($sums as $index => $sum) {
            if ($blockPixels[$index] > 0) {
                $max = max($max, $sum / $blockPixels[$index]);
            }
        }

        return $max;
    }

    private function decode(string $contents): ?GdImage
    {
        $image = GdDecoder::decode($contents);

        if ($image === null) {
            return null;
        }

        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * MD5 of the pixels as red, green, blue and opacity with one byte each, row by row. File names are made of
     * it, so it has to stay the same.
     */
    private static function hashPixels(GdImage $image): string
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $opacities = array_map(
            static fn (int $alpha): int => (int) round((self::GD_ALPHA_MAX - $alpha) * 255 / self::GD_ALPHA_MAX),
            range(0, self::GD_ALPHA_MAX),
        );
        $hash = hash_init('md5');

        for ($y = 0; $y < $height; $y++) {
            $pixels = [];

            for ($x = 0; $x < $width; $x++) {
                $colour = (int) imagecolorat($image, $x, $y);
                $pixels[] = ($colour & 0xFFFFFF) << 8 | $opacities[$colour >> 24];
            }

            hash_update($hash, pack('N*', ...$pixels));
        }

        return hash_final($hash);
    }
}
