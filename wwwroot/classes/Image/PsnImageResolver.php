<?php

declare(strict_types=1);

require_once __DIR__ . '/PsnImageType.php';
require_once __DIR__ . '/PsnImageAnalyzer.php';
require_once __DIR__ . '/PsnImageRegistry.php';

/**
 * Stores downloaded PSN artwork under a stable filename.
 *
 * PSN (Akamai Image Manager) may answer the same image URL with the original PNG one
 * day and with a palette PNG or JPEG derivative the next. Hashing the pixels gives each
 * derivative its own filename, which used to create bogus history entries and made icons
 * flip back and forth. This resolver maps every variant of a picture to one canonical
 * file and keeps the best variant in it:
 *
 *  1. A known variant (pixel MD5 in psn100_image_variant) resolves immediately.
 *  2. Otherwise the file currently referenced by the caller, and registered files with
 *     the same width, height and difference hash, are compared pixel by pixel.
 *  3. Only when nothing matches is the download stored as a new canonical file, named
 *     after its pixel MD5 exactly as before.
 *
 * When the new download is a better variant than the stored file, the file's contents are
 * replaced in place; the filename, and therefore every database reference, stays the same.
 */
final readonly class PsnImageResolver
{
    private const string PLACEHOLDER_FILENAME = '.png';

    public function __construct(
        final private PsnImageAnalyzer $analyzer,
        final private PsnImageRegistry $registry,
    ) {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new PsnImageAnalyzer(), new PsnImageRegistry($database));
    }

    /**
     * @return string|null The filename to reference, or null when the contents are not a
     *                     decodable image (the caller then falls back to legacy naming).
     *
     * @throws RuntimeException When the file cannot be written.
     */
    public function store(
        PsnImageType $type,
        string $directory,
        string $extension,
        string $contents,
        ?string $currentFilename = null,
    ): ?string {
        $fingerprint = $this->analyzer->fingerprint($contents);
        if ($fingerprint === null) {
            return null;
        }

        $knownFilename = $this->registry->findVariantFilename($type, $fingerprint->pixelMd5);
        if ($knownFilename !== null) {
            $path = $directory . $knownFilename;
            if (!is_file($path)) {
                $this->writeAtomically($path, $contents);
                $this->registry->updateStoredVariant($type, $knownFilename, $fingerprint);
            } else {
                $this->keepBestVariant($type, $directory, $knownFilename, $fingerprint, $contents);
            }

            return $knownFilename;
        }

        foreach ($this->candidateFilenames($type, $directory, $fingerprint, $currentFilename) as $candidate) {
            $candidateContents = @file_get_contents($directory . $candidate);
            if ($candidateContents === false || !$this->analyzer->isSameImage($contents, $candidateContents)) {
                continue;
            }

            $candidateFingerprint = $this->analyzer->fingerprint($candidateContents);
            if ($candidateFingerprint !== null) {
                $this->registry->registerImage($type, $candidate, $candidateFingerprint);
                $this->registry->registerVariant($type, $candidateFingerprint->pixelMd5, $candidate);
            }

            $this->registry->registerVariant($type, $fingerprint->pixelMd5, $candidate);
            $this->keepBestVariant($type, $directory, $candidate, $fingerprint, $contents);

            return $candidate;
        }

        $filename = $fingerprint->pixelMd5 . $extension;
        $path = $directory . $filename;
        if (!is_file($path)) {
            $this->writeAtomically($path, $contents);
        }

        $this->registry->registerImage($type, $filename, $fingerprint);
        $this->registry->registerVariant($type, $fingerprint->pixelMd5, $filename);

        return $filename;
    }

    /**
     * @return list<string>
     */
    private function candidateFilenames(
        PsnImageType $type,
        string $directory,
        PsnImageFingerprint $fingerprint,
        ?string $currentFilename,
    ): array {
        $candidates = [];

        if ($currentFilename !== null
            && $currentFilename !== ''
            && $currentFilename !== self::PLACEHOLDER_FILENAME
            && basename($currentFilename) === $currentFilename
            && is_file($directory . $currentFilename)
        ) {
            $candidates[] = $currentFilename;
        }

        foreach ($this->registry->findCandidateFilenames($type, $fingerprint) as $filename) {
            if (!in_array($filename, $candidates, true) && is_file($directory . $filename)) {
                $candidates[] = $filename;
            }
        }

        return $candidates;
    }

    private function keepBestVariant(
        PsnImageType $type,
        string $directory,
        string $filename,
        PsnImageFingerprint $incoming,
        string $contents,
    ): void {
        $this->registry->withFileLock(
            $type,
            $filename,
            function () use ($type, $directory, $filename, $incoming, $contents): void {
                $this->replaceIfBetter($type, $directory, $filename, $incoming, $contents);
            },
        );
    }

    private function replaceIfBetter(
        PsnImageType $type,
        string $directory,
        string $filename,
        PsnImageFingerprint $incoming,
        string $contents,
    ): void {
        $path = $directory . $filename;
        $stored = $this->registry->findImage($type, $filename);

        if ($stored === null) {
            $storedContents = @file_get_contents($path);
            $storedFingerprint = $storedContents === false ? null : $this->analyzer->fingerprint($storedContents);
            if ($storedFingerprint === null) {
                return;
            }

            $this->registry->registerImage($type, $filename, $storedFingerprint);
            $stored = ['encoding' => $storedFingerprint->encoding, 'byte_size' => $storedFingerprint->byteSize];
        }

        if (!$incoming->isBetterThan($stored['encoding'], $stored['byte_size'])) {
            return;
        }

        $this->writeAtomically($path, $contents);
        $this->registry->updateStoredVariant($type, $filename, $incoming);
    }

    private function writeAtomically(string $path, string $contents): void
    {
        $temporaryPath = sprintf('%s.%s.tmp', $path, bin2hex(random_bytes(6)));

        if (@file_put_contents($temporaryPath, $contents) === false) {
            throw new RuntimeException(sprintf('Unable to write "%s".', $temporaryPath));
        }

        if (!@rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new RuntimeException(sprintf('Unable to move "%s" into place.', $path));
        }
    }
}
