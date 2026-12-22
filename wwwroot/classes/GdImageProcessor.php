<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GdImageProcessor implements ImageProcessorInterface
{
    #[\Override]
    public function isSupported(): bool
    {
        return extension_loaded('gd');
    }

    #[\Override]
    public function createImageFromString(string $contents): ?\GdImage
    {
        try {
            $image = @imagecreatefromstring($contents);
        } catch (\ValueError) {
            return null;
        }

        if ($image === false) {
            return null;
        }

        return $image;
    }

    #[\Override]
    public function destroyImage(\GdImage $image): void
    {
        // No-op: GdImage objects are automatically cleaned up in PHP 8.0+
    }

    #[\Override]
    public function getWidth(\GdImage $image): int
    {
        return imagesx($image);
    }

    #[\Override]
    public function getHeight(\GdImage $image): int
    {
        return imagesy($image);
    }

    #[\Override]
    public function isTrueColor(\GdImage $image): bool
    {
        return imageistruecolor($image);
    }

    #[\Override]
    public function convertPaletteToTrueColor(\GdImage $image): void
    {
        (void) @imagepalettetotruecolor($image);
    }

    #[\Override]
    public function getColorAt(\GdImage $image, int $x, int $y): int
    {
        $color = @imagecolorat($image, $x, $y);
        if ($color === false) {
            throw new \OutOfBoundsException(sprintf('Pixel %d,%d is outside the image.', $x, $y));
        }

        return $color;
    }

    #[\Override]
    public function getColorComponents(\GdImage $image, int $color): array
    {
        return imagecolorsforindex($image, $color);
    }
}
