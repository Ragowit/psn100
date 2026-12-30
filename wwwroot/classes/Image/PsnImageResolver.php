<?php

declare(strict_types=1);

namespace PSN100\Image;

use PDO;

/**
 * Stores downloaded PSN artwork under a stable filename.
 *
 * PSN (Akamai Image Manager) may answer the same image URL with the original PNG one
 * day and with a palette PNG or JPEG derivative the next. Hashing the pixels gives each
 * derivative its own filename, which used to create bogus history entries and made icons
 * flip back and forth. This resolver keeps one filename per trophy, group or title icon
 * across such re-encodes and keeps the best variant in it:
 *
 *  1. The download is compared with the file the caller currently references (the same
 *     trophy, group or title). When it is the same picture, that filename is kept.
 *  2. Otherwise, a download whose exact pixels are already known (psn100_image_variant)
 *     resolves to the file that holds them.
 *  3. Otherwise it is stored as a new file, named after its pixel MD5 exactly as before.
 *
 * Downloads are never matched against other trophies by similarity: series and tier
 * icons (LEVEL 1/LEVEL 2, bronze/silver) can be too alike for any pixel threshold.
 *
 * When the new download is a better variant than the stored file, the file's contents are
 * replaced in place; the filename, and therefore every database reference, stays the same.
 */
final readonly class PsnImageResolver
{
    public function __construct(
        private PsnImageRegistry $registry,
        private ImageDirectory $images = new ImageDirectory(),
        private PsnImageAnalyzer $analyzer = new PsnImageAnalyzer(),
    ) {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database, ImageDirectory $images = new ImageDirectory()): self
    {
        return new self(new PsnImageRegistry($database), $images);
    }

    /**
     * Whether a picture is in place. The placeholder never is.
     */
    public function hasFile(PsnImageType $type, string $filename): bool
    {
        return $filename !== '' && $this->images->contains(self::path($type, $filename));
    }

    /**
     * @param string $url where the contents were downloaded from
     * @return string|null The filename to reference, or null when the contents are not a picture.
     * @throws ImageNotSavedException
     */
    public function store(
        PsnImageType $type,
        string $url,
        string $contents,
        ?string $currentFilename = null,
    ): ?string {
        $currentContents = $currentFilename === null ? null : $this->images->read(self::path($type, $currentFilename));

        if ($currentFilename !== null && $currentContents === $contents) {
            return $currentFilename;
        }

        $fingerprint = $this->analyzer->fingerprint($contents);

        if ($fingerprint === null) {
            return null;
        }

        $newFilename = $fingerprint->pixelMd5 . self::extensionOf($url);
        $knownFilename = $this->registry->findVariantFilename($type, $fingerprint->pixelMd5);

        if ($currentFilename !== null && $currentContents !== null) {
            if ($currentFilename === $knownFilename || $currentFilename === $newFilename) {
                $this->keepBestVariant($type, $currentFilename, $fingerprint, $contents);

                return $currentFilename;
            }

            if ($this->analyzer->isSameImage($contents, $currentContents)) {
                $currentFingerprint = $this->analyzer->fingerprint($currentContents);
                if ($currentFingerprint !== null) {
                    $this->registry->registerImage($type, $currentFilename, $currentFingerprint);
                    $this->registry->registerVariant($type, $currentFingerprint->pixelMd5, $currentFilename);
                }

                $this->registry->registerVariant($type, $fingerprint->pixelMd5, $currentFilename);
                $this->keepBestVariant($type, $currentFilename, $fingerprint, $contents);

                return $currentFilename;
            }
        }

        if ($knownFilename !== null) {
            if ($this->hasFile($type, $knownFilename)) {
                $this->keepBestVariant($type, $knownFilename, $fingerprint, $contents);
            } else {
                $this->images->write(self::path($type, $knownFilename), $contents);
                $this->registry->updateStoredVariant($type, $knownFilename, $fingerprint);
            }

            return $knownFilename;
        }

        if (!$this->hasFile($type, $newFilename)) {
            $this->images->write(self::path($type, $newFilename), $contents);
        }

        $this->registry->registerImage($type, $newFilename, $fingerprint);
        $this->registry->registerVariant($type, $fingerprint->pixelMd5, $newFilename);

        return $newFilename;
    }

    private function keepBestVariant(
        PsnImageType $type,
        string $filename,
        PsnImageFingerprint $incoming,
        string $contents,
    ): void {
        $this->registry->withFileLock(
            $type,
            $filename,
            function () use ($type, $filename, $incoming, $contents): void {
                $this->replaceIfBetter($type, $filename, $incoming, $contents);
            },
        );
    }

    private function replaceIfBetter(
        PsnImageType $type,
        string $filename,
        PsnImageFingerprint $incoming,
        string $contents,
    ): void {
        $stored = $this->registry->findImage($type, $filename);

        if ($stored === null) {
            $storedContents = $this->images->read(self::path($type, $filename));
            $storedFingerprint = $storedContents === null ? null : $this->analyzer->fingerprint($storedContents);
            if ($storedFingerprint === null) {
                return;
            }

            $this->registry->registerImage($type, $filename, $storedFingerprint);
            $stored = ['encoding' => $storedFingerprint->encoding, 'byte_size' => $storedFingerprint->byteSize];
        }

        if (!$incoming->isBetterThan($stored['encoding'], $stored['byte_size'])) {
            return;
        }

        $this->images->write(self::path($type, $filename), $contents);
        $this->registry->updateStoredVariant($type, $filename, $incoming);
    }

    private static function path(PsnImageType $type, string $filename): string
    {
        return $type->value . '/' . $filename;
    }

    /**
     * The name of a file only says what Sony calls it: a .png can hold a JPEG picture. It is one of these three,
     * so nothing else can end up in a public folder, and a filename always fits in its column.
     */
    private static function extensionOf(string $url): string
    {
        $path = \Uri\WhatWg\Url::parse($url)?->getPath() ?? '';

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => '.jpg',
            'gif' => '.gif',
            default => '.png',
        };
    }
}
