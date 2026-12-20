<?php

declare(strict_types=1);

namespace PSN100\Cron;

use Closure;
use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Detects that the PHP code on disk has changed since a long-running process started.
 *
 * Scan workers run in an endless loop and keep the classes they loaded at start-up, so an
 * upload only reaches them once they restart. The worker asks this watcher between players
 * and exits cleanly when the code changed; cron (flock per worker) starts a fresh process
 * with the new code within a minute.
 */
final class CodeChangeWatcher
{
    private readonly Closure $clock;
    private readonly string $baseline;
    private int $lastCheck;
    private ?string $pending = null;
    private int $pendingSince = 0;

    /**
     * @param list<string> $directories directories whose *.php files are watched (recursively), or single files
     * @param int $checkIntervalSeconds minimum time between two scans of the directories
     * @param int $settleSeconds how long the changed code must stay the same, so a running upload has finished
     * @param (Closure(): int)|null $clock returns the current Unix time
     */
    public function __construct(
        private readonly array $directories,
        private readonly int $checkIntervalSeconds = 60,
        private readonly int $settleSeconds = 30,
        ?Closure $clock = null,
    ) {
        if ($directories === []) {
            throw new InvalidArgumentException('At least one directory must be watched.');
        }

        if ($checkIntervalSeconds < 0 || $settleSeconds < 0) {
            throw new InvalidArgumentException('Intervals must not be negative.');
        }

        $this->clock = $clock ?? static fn (): int => time();
        $this->baseline = $this->fingerprint();
        $this->lastCheck = ($this->clock)();
    }

    public static function forApplicationCode(): self
    {
        $wwwroot = dirname(__DIR__, 2);

        // Composer rewrites vendor/composer/installed.php on every install or update, so watching it
        // catches dependency updates without scanning all of vendor/.
        return new self([
            $wwwroot . '/classes',
            $wwwroot . '/cron',
            $wwwroot . '/autoload.php',
            $wwwroot . '/vendor/composer/installed.php',
        ]);
    }

    /**
     * True once the watched files differ from start-up and have stayed the same for the settle time.
     *
     * Files are compared by path, size and modification time, so uploads that keep the original
     * (older) timestamps are noticed as well.
     */
    public function hasChanged(): bool
    {
        $now = ($this->clock)();

        if ($now - $this->lastCheck < $this->checkIntervalSeconds) {
            return false;
        }

        $this->lastCheck = $now;
        $current = $this->fingerprint();

        if ($current === $this->baseline) {
            $this->pending = null;

            return false;
        }

        if ($current !== $this->pending) {
            $this->pending = $current;
            $this->pendingSince = $now;
        }

        return $now - $this->pendingSince >= $this->settleSeconds;
    }

    private function fingerprint(): string
    {
        clearstatcache();
        $entries = [];

        foreach ($this->directories as $directory) {
            if (is_file($directory)) {
                $entries[] = $directory . "\0" . filesize($directory) . "\0" . filemtime($directory);
                continue;
            }

            if (!is_dir($directory)) {
                continue;
            }

            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
            );

            /** @var SplFileInfo $file */
            foreach ($files as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $entries[] = $file->getPathname() . "\0" . $file->getSize() . "\0" . $file->getMTime();
                }
            }
        }

        sort($entries);

        return hash('sha256', implode("\n", $entries));
    }
}
