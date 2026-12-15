<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use PDO;
use RuntimeException;
use PSN100\Image\PsnImageAnalyzer;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/../../ImageProcessor.php';
require_once __DIR__ . '/../../ImageHashCalculator.php';

/**
 * Phase 1: decodes every stored file once and records its fingerprint in the work table.
 * Resumable: files already indexed are skipped.
 */
final readonly class ImageMigrationIndexer
{
    private const int BATCH_SIZE = 500;

    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        private ImageMigrationRepository $repository,
        private PsnImageAnalyzer $analyzer,
        private \Closure $output,
    ) {
    }

    /**
     * @return array{indexed: int, undecodable: int, skipped: int}
     */
    public function index(
        PsnImageType $type,
        string $directory,
        ?int $limit = null,
        int $shardIndex = 0,
        int $shardCount = 1,
    ): array {
        $known = $this->repository->indexedFilenames($type);
        $database = $this->repository->database();
        $indexed = 0;
        $undecodable = 0;
        $skipped = 0;
        $started = microtime(true);

        $database->beginTransaction();

        try {
            foreach ($this->listFiles($directory) as $filename) {
                // Several processes can index in parallel, each taking its own share.
                if ($shardCount > 1 && crc32($filename) % $shardCount !== $shardIndex) {
                    continue;
                }

                if (isset($known[$filename])) {
                    $skipped++;
                    continue;
                }

                if ($limit !== null && $indexed + $undecodable >= $limit) {
                    break;
                }

                $contents = @file_get_contents($directory . $filename);
                $analysis = $contents === false ? null : $this->analyzer->analyze($contents);
                $this->repository->insert($type, $filename, $analysis);

                if ($analysis === null) {
                    $undecodable++;
                    ($this->output)(sprintf('  undecodable: %s/%s', $type->value, $filename));
                } else {
                    $indexed++;
                }

                if (($indexed + $undecodable) % self::BATCH_SIZE === 0) {
                    $database->commit();
                    $database->beginTransaction();
                    ($this->output)(sprintf(
                        '  %s: %d indexed, %d skipped, %.0f files/s',
                        $type->value,
                        $indexed + $undecodable,
                        $skipped,
                        ($indexed + $undecodable) / max(0.001, microtime(true) - $started),
                    ));
                }
            }

            $database->commit();
        } catch (\Throwable $exception) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }

            throw $exception;
        }

        return ['indexed' => $indexed, 'undecodable' => $undecodable, 'skipped' => $skipped];
    }

    /**
     * Regular files only; dotfiles and temporary files from in-flight writes are ignored.
     *
     * @return iterable<string>
     */
    private function listFiles(string $directory): iterable
    {
        $handle = @opendir($directory);
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open directory "%s".', $directory));
        }

        try {
            while (($entry = readdir($handle)) !== false) {
                if (str_starts_with($entry, '.') || str_ends_with($entry, '.tmp')) {
                    continue;
                }

                if (is_file($directory . $entry)) {
                    yield $entry;
                }
            }
        } finally {
            closedir($handle);
        }
    }
}
