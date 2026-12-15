<?php

declare(strict_types=1);

namespace PSN100;

interface ImageProcessorInterface
{
    public function isSupported(): bool;

    public function createImageFromString(string $contents): ?\GdImage;

    public function destroyImage(\GdImage $image): void;

    public function getWidth(\GdImage $image): int;

    public function getHeight(\GdImage $image): int;

    public function isTrueColor(\GdImage $image): bool;

    public function convertPaletteToTrueColor(\GdImage $image): void;

    public function getColorAt(\GdImage $image, int $x, int $y): int;

    /**
     * @return array{red: int, green: int, blue: int, alpha: int}
     */
    public function getColorComponents(\GdImage $image, int $color): array;
}
