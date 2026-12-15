<?php

declare(strict_types=1);

namespace PSN100;

use PDOException;
use PSN100\Admin\GameRescanService;
use PSN100\Cron\ThirtyMinuteCronJob;
use PSN100\Image\PsnImageResolver;
use PSN100\Image\PsnImageType;
use RuntimeException;

/**
 * Downloads PSN trophy artwork and stores hashed filenames on disk.
 *
 * Encapsulates the remote fetch, filename hashing, and persistence rules that
 * were previously duplicated in ThirtyMinuteCronJob and GameRescanService.
 */
final readonly class TrophyImageDownloader
{
    public const string PLACEHOLDER_FILENAME = '.png';

    public function __construct(
        private ImageHashCalculator $imageHashCalculator,
        private ?\Closure $logger = null,
        private ?\Closure $remoteFileFetcher = null,
        private ?PsnImageResolver $imageResolver = null,
    ) {
    }

    #[\NoDiscard]
    public function withLogger(?\Closure $logger): self
    {
        return clone($this, ['logger' => $logger]);
    }

    /**
     * Player-scan flow: log download failures when no usable cache exists and
     * fall back to the shared placeholder filename.
     */
    #[\NoDiscard]
    public function downloadMandatoryForScan(
        string $url,
        string $directory,
        string $description,
        ?string $existingFilename = null,
    ): string {
        $contents = $this->fetchRemoteFile($url);
        if ($contents === null) {
            if ($this->shouldLogDownloadFailure($existingFilename)) {
                $this->log(sprintf('Unable to download %s from "%s".', $description, $url));
            }

            return self::PLACEHOLDER_FILENAME;
        }

        $storedFilename = $this->storeImageContentsForScan(
            $url,
            $directory,
            $description,
            $contents,
            $existingFilename
        );

        return $storedFilename ?? self::PLACEHOLDER_FILENAME;
    }

    /**
     * Player-scan flow for optional reward images.
     */
    #[\NoDiscard]
    public function downloadOptionalForScan(
        ?string $url,
        string $directory,
        string $description,
        ?string $existingFilename = null,
    ): ?string {
        if ($url === null || $url === '') {
            return null;
        }

        $contents = $this->fetchRemoteFile($url);
        if ($contents === null) {
            if ($this->shouldLogDownloadFailure($existingFilename)) {
                $this->log(sprintf('Unable to download %s from "%s".', $description, $url));
            }

            return self::PLACEHOLDER_FILENAME;
        }

        $storedFilename = $this->storeImageContentsForScan(
            $url,
            $directory,
            $description,
            $contents,
            $existingFilename
        );

        return $storedFilename ?? self::PLACEHOLDER_FILENAME;
    }

    /**
     * Admin rescan flow: reuse an existing cached filename when the remote file
     * is unavailable, otherwise throw so the rescan can abort visibly.
     */
    #[\NoDiscard]
    public function downloadMandatoryForRescan(
        string $url,
        string $directory,
        ?string $existingFilename = null,
    ): string {
        $contents = $this->fetchRemoteFile($url);
        if ($contents === null) {
            if ($existingFilename !== null && $existingFilename !== '') {
                $this->log(
                    sprintf('Reusing cached image "%s" because "%s" is unavailable.', $existingFilename, $url)
                );

                return $existingFilename;
            }

            $this->log(sprintf('Unable to download image from "%s".', $url));

            throw new RuntimeException(sprintf('Unable to download image from "%s".', $url));
        }

        return $this->storeImageContentsForRescan($url, $directory, $contents, $existingFilename);
    }

    /**
     * Admin rescan flow for optional reward images.
     */
    #[\NoDiscard]
    public function downloadOptionalForRescan(
        ?string $url,
        string $directory,
        ?string $existingFilename = null,
    ): ?string {
        if ($url === null || $url === '') {
            return $existingFilename;
        }

        $contents = $this->fetchRemoteFile($url);
        if ($contents === null) {
            if ($existingFilename !== null && $existingFilename !== '') {
                $this->log(
                    sprintf(
                        'Keeping cached optional image "%s" because "%s" is unavailable.',
                        $existingFilename,
                        $url
                    )
                );
            }

            return $existingFilename;
        }

        return $this->storeImageContentsForRescan($url, $directory, $contents, $existingFilename);
    }

    public function fetchRemoteFile(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        if ($this->remoteFileFetcher !== null) {
            return ($this->remoteFileFetcher)($url);
        }

        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $context = stream_context_create([
                'http' => [
                    'timeout' => 30,
                    'ignore_errors' => true,
                ],
            ]);

            http_clear_last_response_headers();
            $contents = @file_get_contents($url, false, $context);
            if ($contents !== false) {
                $statusLine = array_first(http_get_last_response_headers() ?? []) ?? '';
                if ($statusLine === '' || preg_match('/^HTTP\/\S+\s+2\d\d\b/', $statusLine)) {
                    return $contents;
                }
            }

            if ($attempt === 1) {
                sleep(3);
            }
        }

        return null;
    }

    #[\NoDiscard]
    public function buildFilename(string $url, string $contents): string
    {
        $hash = $this->imageHashCalculator->calculate($contents) ?? md5($contents);

        return $hash . $this->extensionFromUrl($url);
    }

    private function extensionFromUrl(string $url): string
    {
        return (\Uri\WhatWg\Url::parse($url)?->getPath() ?? '')
            |> (fn (string $path): string => pathinfo($path, PATHINFO_EXTENSION))
            |> strtolower(...)
            |> (fn (string $ext): string => $ext === '' ? '' : '.' . $ext);
    }

    /**
     * Resolves the download to a canonical filename through the image registry so that
     * re-encoded variants of the same picture keep the filename already in use.
     *
     * @return string|null Null when no resolver applies and legacy naming should be used.
     *
     * @throws RuntimeException When the file cannot be written.
     */
    private function resolveWithRegistry(
        string $url,
        string $directory,
        string $contents,
        ?string $existingFilename,
    ): ?string {
        if ($this->imageResolver === null) {
            return null;
        }

        $type = PsnImageType::fromDirectory($directory);
        if ($type === null) {
            return null;
        }

        try {
            return $this->imageResolver->store(
                $type,
                $directory,
                $this->extensionFromUrl($url),
                $contents,
                $existingFilename,
            );
        } catch (PDOException $exception) {
            $this->log(sprintf(
                'Image registry unavailable (%s); storing "%s" without variant matching.',
                $exception->getMessage(),
                $url
            ));

            return null;
        }
    }

    private function shouldLogDownloadFailure(?string $existingFilename): bool
    {
        if ($existingFilename === null || $existingFilename === '') {
            return true;
        }

        return $existingFilename !== self::PLACEHOLDER_FILENAME;
    }

    private function storeImageContentsForScan(
        string $url,
        string $directory,
        string $description,
        string $contents,
        ?string $existingFilename = null,
    ): ?string {
        try {
            $resolvedFilename = $this->resolveWithRegistry($url, $directory, $contents, $existingFilename);
        } catch (RuntimeException $exception) {
            $this->log(sprintf('Unable to save %s from "%s": %s', $description, $url, $exception->getMessage()));

            return null;
        }

        if ($resolvedFilename !== null) {
            return $resolvedFilename;
        }

        $filename = $this->buildFilename($url, $contents);
        $path = $directory . $filename;

        if (!file_exists($path)) {
            if (@file_put_contents($path, $contents) === false) {
                $this->log(sprintf('Unable to save %s from "%s" to "%s".', $description, $url, $path));

                return null;
            }
        }

        return $filename;
    }

    private function storeImageContentsForRescan(
        string $url,
        string $directory,
        string $contents,
        ?string $existingFilename = null,
    ): string {
        $resolvedFilename = $this->resolveWithRegistry($url, $directory, $contents, $existingFilename);
        if ($resolvedFilename !== null) {
            return $resolvedFilename;
        }

        $filename = $this->buildFilename($url, $contents);
        $path = $directory . $filename;

        if (!file_exists($path)) {
            file_put_contents($path, $contents);
        }

        return $filename;
    }

    private function log(string $message): void
    {
        if ($this->logger === null) {
            return;
        }

        ($this->logger)($message);
    }
}
