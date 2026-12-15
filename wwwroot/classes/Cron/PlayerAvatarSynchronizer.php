<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\AvatarSize;
use PSN100\ImageHashCalculator;
use RuntimeException;

/**
 * Downloads PSN profile avatars, deduplicates them via perceptual hash, and caches
 * filenames in psn100_avatars.
 *
 * Encapsulates avatar filesystem and catalog logic that was previously embedded in
 * PlayerScanProfileSynchronizer.
 */
final readonly class PlayerAvatarSynchronizer
{
    /**
     * Extensions that may be written to the public avatar directory.
     */
    private const array ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp'];

    private const int DOWNLOAD_TIMEOUT_SECONDS = 30;

    /**
     * @param (\Closure(string): ?string)|null $remoteFileFetcher Returns the body, or null on failure.
     */
    public function __construct(
        private PDO $database,
        private ImageHashCalculator $imageHashCalculator,
        private string $avatarStorageDirectory = '/home/psn100/public_html/img/avatar/',
        private ?\Closure $remoteFileFetcher = null,
    ) {
    }

    public function synchronizeFromPsnUser(object $user): string
    {
        $avatarUrls = $user->avatarUrls();
        if (!is_array($avatarUrls)) {
            return '';
        }

        foreach (AvatarSize::preferenceOrder() as $size) {
            $avatarUrl = $avatarUrls[$size->value] ?? null;
            if (!is_string($avatarUrl) || $avatarUrl === '') {
                continue;
            }

            $knownFilename = $this->findKnownAvatarFilename($avatarUrl);
            if ($knownFilename !== null) {
                return $knownFilename;
            }

            $extension = self::extensionFromUrl($avatarUrl);
            if ($extension === null) {
                continue;
            }

            $avatarContents = $this->fetchRemoteFile($avatarUrl);
            if ($avatarContents === null) {
                continue;
            }

            $newPHash = $this->imageHashCalculator->calculatePHash($avatarContents);
            if ($newPHash === null) {
                continue;
            }

            $newPHash = $this->findSimilarPHash($newPHash) ?? $newPHash;
            $avatarFilename = $newPHash . '.' . $extension;
            $avatarPath = $this->avatarStorageDirectory . $avatarFilename;

            if (!file_exists($avatarPath)) {
                $this->writeFileAtomically($avatarPath, $avatarContents);
            }

            $query = $this->database->prepare(
                'INSERT INTO psn100_avatars(size, avatar_url, md5_hash, extension)
                VALUES(:size, :avatar_url, :md5_hash, :extension)'
            );
            $query->bindValue(':size', $size->value, PDO::PARAM_STR);
            $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
            $query->bindValue(':md5_hash', $newPHash, PDO::PARAM_STR);
            $query->bindValue(':extension', $extension, PDO::PARAM_STR);
            $query->execute();

            return $avatarFilename;
        }

        return '';
    }

    private function findKnownAvatarFilename(string $avatarUrl): ?string
    {
        $query = $this->database->prepare(
            'SELECT md5_hash, extension FROM psn100_avatars WHERE avatar_url = :avatar_url'
        );
        $query->bindValue(':avatar_url', $avatarUrl, PDO::PARAM_STR);
        $query->execute();
        $result = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($result)) {
            return null;
        }

        return $result['md5_hash'] . '.' . $result['extension'];
    }

    private function findSimilarPHash(string $pHash): ?string
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT md5_hash FROM psn100_avatars WHERE md5_hash IS NOT NULL'
        );
        $query->execute();
        $existingPHashes = $query->fetchAll(PDO::FETCH_COLUMN);

        $match = array_find(
            $existingPHashes,
            fn (mixed $existingPHash): bool => is_string($existingPHash)
                && $this->imageHashCalculator->getHammingDistance($pHash, $existingPHash) <= 10
        );

        return is_string($match) ? $match : null;
    }

    /**
     * Returns the lower-case extension of the URL path, or null when it is not an
     * allowed image extension.
     */
    private static function extensionFromUrl(string $url): ?string
    {
        $extension = (\Uri\WhatWg\Url::parse($url)?->getPath() ?? '')
            |> (fn (string $path): string => pathinfo($path, PATHINFO_EXTENSION))
            |> strtolower(...);

        return in_array($extension, self::ALLOWED_EXTENSIONS, true) ? $extension : null;
    }

    private function fetchRemoteFile(string $url): ?string
    {
        if ($this->remoteFileFetcher !== null) {
            return ($this->remoteFileFetcher)($url);
        }

        $context = stream_context_create([
            'http' => [
                'timeout' => self::DOWNLOAD_TIMEOUT_SECONDS,
                'ignore_errors' => true,
            ],
        ]);

        http_clear_last_response_headers();
        $contents = @file_get_contents($url, false, $context);
        if ($contents === false || $contents === '') {
            return null;
        }

        // Redirects add one status line per response; only the final one counts.
        $statusLines = array_filter(
            http_get_last_response_headers() ?? [],
            static fn (string $header): bool => str_starts_with($header, 'HTTP/'),
        );
        $statusLine = array_last($statusLines) ?? '';
        if ($statusLine !== '' && preg_match('/^HTTP\/\S+\s+2\d\d\b/', $statusLine) !== 1) {
            return null;
        }

        return $contents;
    }

    private function writeFileAtomically(string $path, string $contents): void
    {
        $temporaryPath = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (file_put_contents($temporaryPath, $contents) !== strlen($contents)) {
            @unlink($temporaryPath);

            throw new RuntimeException(sprintf('Unable to write avatar file "%s".', $path));
        }

        if (!rename($temporaryPath, $path)) {
            @unlink($temporaryPath);

            throw new RuntimeException(sprintf('Unable to move avatar file into place at "%s".', $path));
        }
    }
}
