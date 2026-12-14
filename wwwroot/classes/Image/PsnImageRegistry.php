<?php

declare(strict_types=1);

require_once __DIR__ . '/PsnImageType.php';
require_once __DIR__ . '/PsnImageEncoding.php';
require_once __DIR__ . '/PsnImageFingerprint.php';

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
    private const string DUPLICATE_KEY_SQLSTATE = '23000';

    public function __construct(
        final private PDO $database,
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
     * Canonical files with the same dimensions and difference hash: candidates that still
     * have to pass the pixel comparison.
     *
     * @return list<string>
     */
    public function findCandidateFilenames(PsnImageType $type, PsnImageFingerprint $fingerprint, int $limit = 20): array
    {
        $query = $this->database->prepare(
            'SELECT filename FROM psn100_image
            WHERE image_type = :image_type AND width = :width AND height = :height AND dhash = :dhash
            ORDER BY filename
            LIMIT ' . max(1, $limit)
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':width', $fingerprint->width, PDO::PARAM_INT);
        $query->bindValue(':height', $fingerprint->height, PDO::PARAM_INT);
        $query->bindValue(':dhash', $fingerprint->dHash, PDO::PARAM_STR);
        $query->execute();

        return array_values(array_map(strval(...), $query->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Registers a canonical file. An existing row is left untouched.
     */
    public function registerImage(PsnImageType $type, string $filename, PsnImageFingerprint $fingerprint): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psn100_image (image_type, filename, width, height, dhash, encoding, byte_size)
            VALUES (:image_type, :filename, :width, :height, :dhash, :encoding, :byte_size)'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->bindValue(':width', $fingerprint->width, PDO::PARAM_INT);
        $query->bindValue(':height', $fingerprint->height, PDO::PARAM_INT);
        $query->bindValue(':dhash', $fingerprint->dHash, PDO::PARAM_STR);
        $query->bindValue(':encoding', $fingerprint->encoding->value, PDO::PARAM_STR);
        $query->bindValue(':byte_size', $fingerprint->byteSize, PDO::PARAM_INT);

        $this->executeIgnoringDuplicate($query);
    }

    /**
     * Maps a variant's pixel hash to its canonical file. An existing mapping is kept.
     */
    public function registerVariant(PsnImageType $type, string $pixelMd5, string $filename): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psn100_image_variant (image_type, pixel_md5, filename)
            VALUES (:image_type, :pixel_md5, :filename)'
        );
        $query->bindValue(':image_type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':pixel_md5', $pixelMd5, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);

        $this->executeIgnoringDuplicate($query);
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

    private function executeIgnoringDuplicate(PDOStatement $query): void
    {
        try {
            $query->execute();
        } catch (PDOException $exception) {
            if ((string) $exception->getCode() !== self::DUPLICATE_KEY_SQLSTATE) {
                throw $exception;
            }
        }
    }
}
