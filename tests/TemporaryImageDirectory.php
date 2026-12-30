<?php

declare(strict_types=1);

use PSN100\Image\ImageDirectory;
use PSN100\Image\PsnImageType;

/**
 * Empty folders for the pictures that a test downloads.
 */
final readonly class TemporaryImageDirectory
{
    public string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/psn100-images-' . bin2hex(random_bytes(6)) . '/';

        foreach (['avatar', ...array_column(PsnImageType::cases(), 'value')] as $folder) {
            mkdir($this->path . $folder, 0777, true);
        }
    }

    public function open(): ImageDirectory
    {
        return new ImageDirectory($this->path);
    }

    /**
     * @return list<string> every file with its folder, also the hidden ones
     */
    public function files(): array
    {
        $files = [];
        foreach (scandir($this->path) as $folder) {
            foreach (str_starts_with($folder, '.') ? [] : scandir($this->path . $folder) as $file) {
                if ($file !== '.' && $file !== '..') {
                    $files[] = $folder . '/' . $file;
                }
            }
        }

        return $files;
    }

    public function delete(): void
    {
        foreach ($this->files() as $file) {
            unlink($this->path . $file);
        }

        foreach (glob($this->path . '*') as $folder) {
            rmdir($folder);
        }

        rmdir($this->path);
    }
}
