<?php

declare(strict_types=1);

namespace PSN100\Image;

/**
 * The folder with the downloaded pictures. The web server hands them out as they are.
 */
final readonly class ImageDirectory
{
    public function __construct(private string $path = __DIR__ . '/../../img/')
    {
    }

    /**
     * @param string $file with its folder, e.g. "trophy/0123456789abcdef0123456789abcdef.png"
     */
    public function contains(string $file): bool
    {
        return is_file($this->path . $file);
    }

    /**
     * @return string|null Null when there is no such file.
     */
    public function read(string $file): ?string
    {
        if (!$this->contains($file)) {
            return null;
        }

        $contents = @file_get_contents($this->path . $file);

        return $contents === false ? null : $contents;
    }

    /**
     * The finished file takes the place of an old one in a single step, so nobody gets half a picture.
     *
     * @throws ImageNotSavedException
     */
    public function write(string $file, string $contents): void
    {
        $path = $this->path . $file;
        $temporaryPath = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (@file_put_contents($temporaryPath, $contents) !== strlen($contents)) {
            @unlink($temporaryPath);

            throw new ImageNotSavedException(sprintf('Unable to write "%s".', $temporaryPath));
        }

        if (!@rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new ImageNotSavedException(sprintf('Unable to move "%s" into place.', $path));
        }
    }
}
