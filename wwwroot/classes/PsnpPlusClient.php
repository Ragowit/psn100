<?php

declare(strict_types=1);

namespace PSN100;

use ErrorException;
use JsonException;
use RuntimeException;

class PsnpPlusClient
{
    private const string DATA_URL = 'https://psnp-plus.huskycode.dev/list.json';

    private const int DOWNLOAD_TIMEOUT_SECONDS = 15;

    /**
     * @var array<int, array<string, mixed>>|null
     */
    private static ?array $cachedList = null;

    private ?string $cacheFilePath = null;

    private static bool $configurationLoaded = false;

    private static ?string $configuredCachePath = null;

    public static function clearCachedList(): void
    {
        self::$cachedList = null;
        self::$configurationLoaded = false;
        self::$configuredCachePath = null;
    }

    /**
     * @param bool $allowRemoteFetch Whether a missing or unreadable cache may be replaced by a
     *     live download. Public page requests pass false so that a slow or unreachable PSNP+
     *     server can never hold a php-fpm worker; the cache is refreshed from the admin page.
     */
    public function __construct(?string $cacheFilePath = null, private readonly bool $allowRemoteFetch = true)
    {
        $this->cacheFilePath = $this->normalizeCachePath(
            $cacheFilePath
            ?? ($_ENV['PSNP_PLUS_CACHE_PATH'] ?? null)
            ?? $this->loadConfiguredCachePath()
        );
    }

    /**
     * @return array<int, int[]>
     */
    public function getTrophiesByPsnprofilesId(): array
    {
        $list = $this->fetchList();

        $trophiesById = [];
        foreach ($list as $psnprofilesId => $entry) {
            $trophies = $entry['trophies'] ?? [];
            if (!is_array($trophies)) {
                $trophies = [];
            }

            $trophiesById[$psnprofilesId] = array_map(intval(...), $trophies);
        }

        return $trophiesById;
    }

    public function getNote(int $psnprofilesId): ?string
    {
        $list = $this->fetchList();
        if (!array_key_exists($psnprofilesId, $list)) {
            return null;
        }

        $note = $list[$psnprofilesId]['note'] ?? null;
        if (!is_string($note)) {
            return null;
        }

        $trimmed = trim($note);

        return $trimmed === '' ? null : $trimmed;
    }

    public function getCacheFilePath(): ?string
    {
        return $this->cacheFilePath;
    }

    public function downloadToPath(string $path): void
    {
        $json = $this->downloadListJson();
        $list = $this->decodeList($json);

        $payload = json_encode(['list' => $list], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            throw new RuntimeException('Unable to encode PSNP+ cache data.');
        }

        $this->writeFileAtomically($path, $payload);

        self::$cachedList = $list;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchList(): array
    {
        if (self::$cachedList !== null) {
            return self::$cachedList;
        }

        $cachedList = $this->loadCachedList();
        if ($cachedList !== null) {
            self::$cachedList = $cachedList;

            return self::$cachedList;
        }

        if (!$this->allowRemoteFetch) {
            return [];
        }

        $list = $this->downloadList();
        self::$cachedList = $list;

        return self::$cachedList;
    }

    private function normalizeCachePath(mixed $cacheFilePath): ?string
    {
        if (!is_string($cacheFilePath)) {
            return null;
        }

        $trimmed = trim($cacheFilePath);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadCachedList(): ?array
    {
        $path = $this->cacheFilePath;
        if ($path === null || !is_file($path)) {
            return null;
        }

        try {
            $json = PhpWarningCapture::run(static fn (): string|false => file_get_contents($path));
        } catch (ErrorException) {
            // An unreadable cache is treated like a missing one.
            return null;
        }

        if ($json === false) {
            return null;
        }

        try {
            return $this->decodeList($json);
        } catch (RuntimeException $exception) {
            return null;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function downloadList(): array
    {
        $json = $this->downloadListJson();

        return $this->decodeList($json);
    }

    protected function downloadListJson(): string
    {
        $context = stream_context_create([
            'http' => [
                'timeout' => self::DOWNLOAD_TIMEOUT_SECONDS,
                'ignore_errors' => true,
            ],
        ]);

        http_clear_last_response_headers();

        try {
            $json = PhpWarningCapture::run(
                static fn (): string|false => file_get_contents(self::DATA_URL, false, $context)
            );
        } catch (ErrorException $exception) {
            throw new RuntimeException('Unable to download PSNP+ data: ' . $exception->getMessage(), 0, $exception);
        }

        if ($json === false) {
            throw new RuntimeException('Unable to download PSNP+ data.');
        }

        $headers = http_get_last_response_headers();
        if (!HttpResponseHeaders::isFinalStatusSuccessful($headers)) {
            throw new RuntimeException(
                'Unable to download PSNP+ data: ' . (HttpResponseHeaders::finalStatusLine($headers) ?? 'unknown status')
            );
        }

        return $json;
    }

    private function loadConfiguredCachePath(): ?string
    {
        if (self::$configurationLoaded) {
            return self::$configuredCachePath;
        }

        self::$configurationLoaded = true;

        $configurationFile = __DIR__ . '/../config/psnp-plus.php';
        if (!is_file($configurationFile)) {
            return null;
        }

        $configuration = include $configurationFile;
        if (!is_array($configuration)) {
            return null;
        }

        $cachePath = $configuration['cache_path'] ?? null;
        if (is_string($cachePath)) {
            self::$configuredCachePath = $this->normalizeCachePath($cachePath);
        }

        return self::$configuredCachePath;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function decodeList(string $json): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Invalid PSNP+ data received.', 0, $exception);
        }
        if (!is_array($decoded) || !isset($decoded['list']) || !is_array($decoded['list'])) {
            throw new RuntimeException('Invalid PSNP+ data received.');
        }

        $normalized = [];
        foreach ($decoded['list'] as $psnprofilesId => $entry) {
            if (!is_array($entry)) {
                $entry = [];
            }

            $normalized[(int) $psnprofilesId] = $entry;
        }

        return $normalized;
    }

    private function writeFileAtomically(string $path, string $contents): void
    {
        $directory = dirname($path);
        if (!is_dir($directory)) {
            throw new RuntimeException('PSNP+ cache directory does not exist.');
        }

        try {
            // tempnam() falls back to the system temp directory with a notice when
            // $directory is not writable; treat that as a failure.
            $temporaryPath = PhpWarningCapture::run(
                static fn (): string|false => tempnam($directory, 'psnp-plus-cache-')
            );
        } catch (ErrorException $exception) {
            throw new RuntimeException('Unable to create PSNP+ cache file: ' . $exception->getMessage(), 0, $exception);
        }

        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create PSNP+ cache file.');
        }

        try {
            $bytesWritten = PhpWarningCapture::run(
                static fn (): int|false => file_put_contents($temporaryPath, $contents)
            );
            if ($bytesWritten === false || $bytesWritten !== strlen($contents)) {
                throw new RuntimeException('Failed to write the full PSNP+ cache file.');
            }

            if (!PhpWarningCapture::run(static fn (): bool => chmod($temporaryPath, 0644))) {
                throw new RuntimeException('Unable to set permissions on PSNP+ cache file.');
            }

            if (!PhpWarningCapture::run(static fn (): bool => rename($temporaryPath, $path))) {
                throw new RuntimeException('Unable to replace PSNP+ cache file.');
            }
        } catch (ErrorException $exception) {
            $this->removeTemporaryFile($temporaryPath);
            throw new RuntimeException('Unable to write PSNP+ cache file: ' . $exception->getMessage(), 0, $exception);
        } catch (RuntimeException $exception) {
            $this->removeTemporaryFile($temporaryPath);
            throw $exception;
        }
    }

    private function removeTemporaryFile(string $path): void
    {
        if (is_file($path)) {
            unlink($path);
        }
    }
}
