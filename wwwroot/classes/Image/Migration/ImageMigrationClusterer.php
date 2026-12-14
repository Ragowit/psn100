<?php

declare(strict_types=1);

require_once __DIR__ . '/../PsnImageAnalyzer.php';
require_once __DIR__ . '/../PsnImageEncoding.php';
require_once __DIR__ . '/../PsnImageFingerprint.php';
require_once __DIR__ . '/ImageMigrationRepository.php';

/**
 * Phase 2: groups indexed files that show the same picture and picks the best one.
 *
 * Candidates must have the same width and height and share at least one 16-bit band of
 * the difference hash (so up to three flipped bits are still found). Cheap filters
 * (Hamming distance, thumbnail distance) run before the full pixel comparison. Every
 * member is finally compared with the chosen canonical file directly, so a chain of
 * near matches can never pull in a picture that differs from the one that is kept.
 * Only the work table is written.
 */
final class ImageMigrationClusterer
{
    public const int MAX_HAMMING_DISTANCE = 8;
    public const float MAX_THUMBNAIL_DISTANCE = 8.0;
    private const int BANDS = 4;

    /** @var array<int, int> */
    private array $parent = [];

    private int $pixelComparisons = 0;

    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        private readonly ImageMigrationRepository $repository,
        private readonly PsnImageAnalyzer $analyzer,
        private readonly \Closure $output,
    ) {
    }

    /**
     * @return array{clusters: int, variants: int, detached: int, pixel_comparisons: int}
     */
    public function cluster(PsnImageType $type, string $directory): array
    {
        $this->parent = [];
        $this->pixelComparisons = 0;
        $this->repository->resetClusters($type);

        for ($band = 0; $band < self::BANDS; $band++) {
            $bucket = [];
            $bucketKey = null;

            foreach ($this->repository->streamByBand($type, $band) as $row) {
                $key = sprintf('%dx%d:%s', $row['width'], $row['height'], substr($row['dhash'], $band * 4, 4));
                if ($key !== $bucketKey) {
                    $this->compareBucket($bucket, $directory);
                    $bucket = [];
                    $bucketKey = $key;
                }

                $bucket[] = $row;
            }

            $this->compareBucket($bucket, $directory);
            ($this->output)(sprintf(
                '  %s: band %d/%d done, %d pixel comparisons so far',
                $type->value,
                $band + 1,
                self::BANDS,
                $this->pixelComparisons,
            ));
        }

        $roots = [];
        foreach (array_keys($this->parent) as $id) {
            $roots[$id] = $this->find($id);
        }

        $database = $this->repository->database();
        $database->beginTransaction();
        $this->repository->saveClusterRoots($roots);
        $database->commit();

        $result = $this->chooseCanonicalFiles($type, $directory);
        $this->repository->finalizeSingletons($type);

        return $result + ['pixel_comparisons' => $this->pixelComparisons];
    }

    /**
     * @param list<array{id: int, filename: string, width: int, height: int, dhash: string, thumbnail: string}> $bucket
     */
    private function compareBucket(array $bucket, string $directory): void
    {
        $count = count($bucket);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $bucket[$i];
                $b = $bucket[$j];

                if ($this->find($a['id']) === $this->find($b['id'])) {
                    continue;
                }

                if (PsnImageAnalyzer::hammingDistance($a['dhash'], $b['dhash']) > self::MAX_HAMMING_DISTANCE
                    || PsnImageAnalyzer::thumbnailDistance($a['thumbnail'], $b['thumbnail']) > self::MAX_THUMBNAIL_DISTANCE
                ) {
                    continue;
                }

                if ($this->isSame($directory, $a['filename'], $b['filename'])) {
                    $this->union($a['id'], $b['id']);
                }
            }
        }
    }

    /**
     * @return array{clusters: int, variants: int, detached: int}
     */
    private function chooseCanonicalFiles(PsnImageType $type, string $directory): array
    {
        $references = $this->repository->currentReferenceCounts($type);
        $database = $this->repository->database();
        $clusters = 0;
        $variants = 0;
        $detached = 0;

        $database->beginTransaction();

        foreach ($this->repository->streamClusters($type) as $members) {
            $best = $this->best($members, $references);
            $canonicalContents = (string) @file_get_contents($directory . $best['filename']);
            $kept = 0;

            foreach ($members as $member) {
                if ($member['id'] === $best['id']) {
                    continue;
                }

                $memberContents = @file_get_contents($directory . $member['filename']);
                $comparison = $memberContents === false
                    ? null
                    : $this->analyzer->compare($canonicalContents, $memberContents);
                $this->pixelComparisons++;

                if ($comparison === null || !$comparison->isSameImage()) {
                    $this->repository->setCanonical($member['id'], null, $member['filename'], $comparison?->describe());
                    $detached++;
                    continue;
                }

                $this->repository->setCanonical($member['id'], $best['id'], $best['filename'], $comparison->describe());
                $kept++;
            }

            if ($kept > 0) {
                $this->repository->setCanonical($best['id'], $best['id'], $best['filename'], null);
                $clusters++;
                $variants += $kept;
            } else {
                $this->repository->setCanonical($best['id'], null, $best['filename'], null);
            }
        }

        $database->commit();

        return ['clusters' => $clusters, 'variants' => $variants, 'detached' => $detached];
    }

    /**
     * Best-variant rule (same as PsnImageFingerprint::isBetterThan), then the file most
     * referenced by current rows, then the lowest filename for a stable result.
     *
     * @param list<array{id: int, filename: string, encoding: string, byte_size: int}> $members
     * @param array<string, int> $references
     * @return array{id: int, filename: string, encoding: string, byte_size: int}
     */
    private function best(array $members, array $references): array
    {
        usort($members, static function (array $a, array $b) use ($references): int {
            $encodingA = PsnImageEncoding::tryFrom($a['encoding']) ?? PsnImageEncoding::Other;
            $encodingB = PsnImageEncoding::tryFrom($b['encoding']) ?? PsnImageEncoding::Other;

            return [
                $encodingB->rank(),
                $encodingB->isLossy() ? $b['byte_size'] : 0,
                $references[$b['filename']] ?? 0,
                $a['filename'],
            ] <=> [
                $encodingA->rank(),
                $encodingA->isLossy() ? $a['byte_size'] : 0,
                $references[$a['filename']] ?? 0,
                $b['filename'],
            ];
        });

        return $members[0];
    }

    private function isSame(string $directory, string $first, string $second): bool
    {
        $a = @file_get_contents($directory . $first);
        $b = @file_get_contents($directory . $second);
        if ($a === false || $b === false) {
            return false;
        }

        $this->pixelComparisons++;

        return $this->analyzer->isSameImage($a, $b);
    }

    private function find(int $id): int
    {
        $root = $id;
        while (isset($this->parent[$root]) && $this->parent[$root] !== $root) {
            $root = $this->parent[$root];
        }

        while (isset($this->parent[$id]) && $this->parent[$id] !== $root) {
            $next = $this->parent[$id];
            $this->parent[$id] = $root;
            $id = $next;
        }

        return $root;
    }

    private function union(int $first, int $second): void
    {
        $rootA = $this->find($first);
        $rootB = $this->find($second);
        if ($rootA === $rootB) {
            return;
        }

        $this->parent[$rootA] ??= $rootA;
        $this->parent[$rootB] = $rootA;
    }
}
