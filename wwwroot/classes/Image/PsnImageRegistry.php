<?php

declare(strict_types=1);

namespace PSN100\Image;

use PDO;
use PSN100\DatabaseLock;

/**
 * Database catalogue of stored PSN artwork.
 *
 * psn100_image holds one row per canonical file (the filename referenced by icon_url /
 * reward_image_url). psn100_image_variant maps the pixel hash of every downloaded
 * variant (original PNG, palette PNG, JPEG, ...) to that canonical file, so a variant
 * that PSN serves again is resolved with a single primary-key lookup.
 */
final readonly class PsnImageRegistry
{
    public function __construct(
        private PDO $database,
    ) {
    }

    public function findVariantFilename(PsnImageType $type, string $pixelMd5): ?string
    {
        $query = $this->database->prepare(
            'SELECT filename FROM psn100_image_variant WHERE image_type = :image_type AND pixel_md5 = :pixel_md5'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':pixel_md5', $pixelMd5, PDO::PARAM_STR);
        $query->execute();
        $filename = $query->fetchColumn();

        return is_string($filename) && $filename !== '' ? $filename : null;
    }

    /**
     * @return array{encoding: PsnImageEncoding, byte_size: int}|null
     */
    public function findImage(PsnImageType $type, string $filename): ?array
    {
        $query = $this->database->prepare(
            'SELECT encoding, byte_size FROM psn100_image WHERE image_type = :image_type AND filename = :filename'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row)) {
            return null;
        }

        return [
            'encoding' => PsnImageEncoding::tryFrom((string) $row['encoding']) ?? PsnImageEncoding::Other,
            'byte_size' => (int) $row['byte_size'],
        ];
    }

    /**
     * Registers a canonical file. An existing row is left untouched.
     */
    public function registerImage(PsnImageType $type, string $filename, PsnImageFingerprint $fingerprint): void
    {
        $query = $this->database->prepare(
            'INSERT IGNORE INTO psn100_image (image_type, filename, encoding, byte_size)
            VALUES (:image_type, :filename, :encoding, :byte_size)'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->bindValue(':encoding', $fingerprint->encoding->value, PDO::PARAM_STR);
        $query->bindValue(':byte_size', $fingerprint->byteSize, PDO::PARAM_INT);
        $query->execute();
    }

    /**
     * Maps a variant's pixel hash to its canonical file. An existing mapping is kept.
     */
    public function registerVariant(PsnImageType $type, string $pixelMd5, string $filename): void
    {
        $query = $this->database->prepare(
            'INSERT IGNORE INTO psn100_image_variant (image_type, pixel_md5, filename)
            VALUES (:image_type, :pixel_md5, :filename)'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':pixel_md5', $pixelMd5, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Records that the canonical file now holds a better variant.
     */
    public function updateStoredVariant(PsnImageType $type, string $filename, PsnImageFingerprint $fingerprint): void
    {
        $query = $this->database->prepare(
            'UPDATE psn100_image SET encoding = :encoding, byte_size = :byte_size
            WHERE image_type = :image_type AND filename = :filename'
        );
        $query->bindValue(':encoding', $fingerprint->encoding->value, PDO::PARAM_STR);
        $query->bindValue(':byte_size', $fingerprint->byteSize, PDO::PARAM_INT);
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Keeps everybody else from replacing a file while $operation finds out whether it has a better variant of it.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    public function withFileLock(PsnImageType $type, string $filename, \Closure $operation): mixed
    {
        // The name of a lock can't have more than 64 characters.
        return DatabaseLock::run(
            $this->database,
            'psn100_image_' . md5($type->value . '/' . $filename),
            $operation
        );
    }
}
