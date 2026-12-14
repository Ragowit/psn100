<?php

declare(strict_types=1);

require_once __DIR__ . '/../PsnImageType.php';
require_once __DIR__ . '/ImageMigrationRepository.php';
require_once __DIR__ . '/ImageReferenceColumn.php';

/**
 * Phase 4: moves files that no row references any more (current or history) out of
 * public_html into a quarantine directory, and back again on request.
 *
 * Files changed within the grace period are never moved, so a download that a scan has
 * just stored but not yet written to the database is left alone. Every move is appended
 * to a manifest (type, filename) used by restore().
 */
final readonly class ImageMigrationQuarantine
{
    public const int DEFAULT_GRACE_SECONDS = 86_400;

    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        final private ImageMigrationRepository $repository,
        final private \Closure $output,
        final private int $graceSeconds = self::DEFAULT_GRACE_SECONDS,
    ) {
    }

    /**
     * @return array{files: int, bytes: int}
     */
    public function quarantine(PsnImageType $type, string $directory, string $quarantineRoot, bool $apply): array
    {
        $referenced = $this->referencedFilenames($type);
        $target = rtrim($quarantineRoot, '/') . '/' . $type->value . '/';
        $manifest = rtrim($quarantineRoot, '/') . '/manifest.tsv';
        $threshold = time() - $this->graceSeconds;
        $files = 0;
        $bytes = 0;

        if ($apply && !is_dir($target) && !@mkdir($target, 0750, true) && !is_dir($target)) {
            throw new RuntimeException(sprintf('Unable to create "%s".', $target));
        }

        $handle = @opendir($directory);
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open directory "%s".', $directory));
        }

        try {
            while (($entry = readdir($handle)) !== false) {
                if (str_starts_with($entry, '.') || isset($referenced[$entry])) {
                    continue;
                }

                $path = $directory . $entry;
                $stat = @stat($path);
                if ($stat === false || !is_file($path) || $stat['mtime'] > $threshold) {
                    continue;
                }

                $files++;
                $bytes += (int) $stat['size'];

                if (!$apply) {
                    continue;
                }

                if (!@rename($path, $target . $entry)) {
                    throw new RuntimeException(sprintf('Unable to move "%s" to "%s".', $path, $target));
                }

                file_put_contents($manifest, $type->value . "\t" . $entry . "\n", FILE_APPEND | LOCK_EX);
            }
        } finally {
            closedir($handle);
        }

        ($this->output)(sprintf(
            '  %s: %s %d files (%.2f GB)',
            $type->value,
            $apply ? 'moved' : 'would move',
            $files,
            $bytes / 1e9,
        ));

        return ['files' => $files, 'bytes' => $bytes];
    }

    /**
     * Moves every file listed in the manifest back to its image directory.
     *
     * @param array<string, string> $directories image type => directory
     */
    public function restore(string $quarantineRoot, array $directories, bool $apply): int
    {
        $manifest = rtrim($quarantineRoot, '/') . '/manifest.tsv';
        $lines = is_file($manifest) ? file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $restored = 0;

        foreach ($lines ?: [] as $line) {
            [$typeValue, $filename] = array_pad(explode("\t", $line, 2), 2, '');
            $source = rtrim($quarantineRoot, '/') . '/' . $typeValue . '/' . $filename;
            $destination = ($directories[$typeValue] ?? '') . $filename;

            if ($filename === '' || basename($filename) !== $filename || !isset($directories[$typeValue]) || !is_file($source)) {
                continue;
            }

            $restored++;
            if ($apply && !is_file($destination) && !@rename($source, $destination)) {
                throw new RuntimeException(sprintf('Unable to restore "%s".', $source));
            }
        }

        ($this->output)(sprintf('  %s %d files', $apply ? 'restored' : 'would restore', $restored));

        return $restored;
    }

    /**
     * @return array<string, true>
     */
    private function referencedFilenames(PsnImageType $type): array
    {
        $referenced = [];
        foreach (ImageReferenceColumn::forType($type) as $column) {
            $rows = $this->repository->database()->query(sprintf(
                'SELECT DISTINCT %1$s FROM %2$s WHERE %1$s IS NOT NULL',
                $column->column,
                $column->table,
            ));
            while (($filename = $rows->fetchColumn()) !== false) {
                $referenced[(string) $filename] = true;
            }
        }

        return $referenced;
    }
}
