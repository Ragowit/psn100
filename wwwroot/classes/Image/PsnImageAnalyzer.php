<?php

declare(strict_types=1);

require_once __DIR__ . '/../ImageProcessor.php';
require_once __DIR__ . '/../ImageHashCalculator.php';
require_once __DIR__ . '/PsnImageEncoding.php';
require_once __DIR__ . '/PsnImageFingerprint.php';
require_once __DIR__ . '/PsnImageComparison.php';
require_once __DIR__ . '/PsnImageAnalysis.php';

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
    private const int DHASH_WIDTH = 9;
    private const int DHASH_HEIGHT = 8;
    private const int THUMBNAIL_SIZE = 8;

    public function __construct(
        final private ImageProcessorInterface $imageProcessor = new GdImageProcessor(),
        final private ImageHashCalculator $hashCalculator = new ImageHashCalculator(),
    ) {
    }

    public function fingerprint(string $contents): ?PsnImageFingerprint
    {
        return $this->analyze($contents)?->fingerprint;
    }

    /**
     * Fingerprint plus a small colour thumbnail, from a single decode.
     */
    public function analyze(string $contents): ?PsnImageAnalysis
    {
        $image = $this->decode($contents);
        if ($image === null) {
            return null;
        }

        $pixelMd5 = $this->hashCalculator->calculateFromImage($image);
        if ($pixelMd5 === null) {
            return null;
        }

        return new PsnImageAnalysis(
            new PsnImageFingerprint(
                imagesx($image),
                imagesy($image),
                PsnImageEncoding::detect($contents),
                $pixelMd5,
                $this->differenceHash($image),
                strlen($contents),
            ),
            $this->thumbnail($image),
        );
    }

    /**
     * Number of differing bits between two 16-character difference hashes.
     */
    public static function hammingDistance(string $first, string $second): int
    {
        if (strlen($first) !== 16 || strlen($second) !== 16) {
            return 64;
        }

        $distance = 0;
        for ($i = 0; $i < 16; $i += 4) {
            $distance += substr_count(
                decbin(hexdec(substr($first, $i, 4)) ^ hexdec(substr($second, $i, 4))),
                '1'
            );
        }

        return $distance;
    }

    /**
     * Mean absolute difference (0-255) between two thumbnails from analyze().
     */
    public static function thumbnailDistance(string $first, string $second): float
    {
        $a = hex2bin($first);
        $b = hex2bin($second);
        if ($a === false || $b === false || strlen($a) !== strlen($b) || $a === '') {
            return 255.0;
        }

        $sum = 0;
        $length = strlen($a);
        for ($i = 0; $i < $length; $i++) {
            $sum += abs(ord($a[$i]) - ord($b[$i]));
        }

        return $sum / $length;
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
     * @param array<int, list<float>> $sums
     * @param array<int, list<int>> $pixels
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
     * @param list<float> $sums
     * @param list<int> $blockPixels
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

    private function decode(string $contents): ?\GdImage
    {
        if ($contents === '' || !$this->imageProcessor->isSupported()) {
            return null;
        }

        $image = $this->imageProcessor->createImageFromString($contents);
        if ($image === null) {
            return null;
        }

        if (imagesx($image) <= 0 || imagesy($image) <= 0) {
            return null;
        }

        if (!imageistruecolor($image)) {
            (void) @imagepalettetotruecolor($image);
        }

        (void) imagealphablending($image, false);
        (void) imagesavealpha($image, true);

        return $image;
    }

    /**
     * 64-bit difference hash over luminance, used to find candidate duplicates quickly.
     */
    private function differenceHash(\GdImage $image): string
    {
        $sample = imagecreatetruecolor(self::DHASH_WIDTH, self::DHASH_HEIGHT);
        (void) imagealphablending($sample, false);
        (void) imagesavealpha($sample, true);
        (void) imagecopyresampled(
            $sample,
            $image,
            0,
            0,
            0,
            0,
            self::DHASH_WIDTH,
            self::DHASH_HEIGHT,
            imagesx($image),
            imagesy($image),
        );

        $hash = '';
        for ($y = 0; $y < self::DHASH_HEIGHT; $y++) {
            $nibble = 0;
            for ($x = 0; $x < self::DHASH_WIDTH - 1; $x++) {
                $bit = $this->luminance(imagecolorat($sample, $x, $y)) > $this->luminance(imagecolorat($sample, $x + 1, $y))
                    ? 1
                    : 0;
                $nibble = ($nibble << 1) | $bit;

                if ($x % 4 === 3) {
                    $hash .= dechex($nibble);
                    $nibble = 0;
                }
            }
        }

        return $hash;
    }

    /**
     * 8x8 RGB thumbnail composited on black, as 384 hex characters.
     */
    private function thumbnail(\GdImage $image): string
    {
        $size = self::THUMBNAIL_SIZE;
        $sample = imagecreatetruecolor($size, $size);
        (void) imagealphablending($sample, true);
        (void) imagecopyresampled($sample, $image, 0, 0, 0, 0, $size, $size, imagesx($image), imagesy($image));

        $bytes = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                $color = imagecolorat($sample, $x, $y);
                $bytes .= chr(($color >> 16) & 0xFF) . chr(($color >> 8) & 0xFF) . chr($color & 0xFF);
            }
        }

        return bin2hex($bytes);
    }

    private function luminance(int $color): float
    {
        return 0.299 * (($color >> 16) & 0xFF) + 0.587 * (($color >> 8) & 0xFF) + 0.114 * ($color & 0xFF);
    }
}
