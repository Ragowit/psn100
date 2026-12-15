<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use PDO;
use PSN100\Image\PsnImageAnalyzer;
use PSN100\Image\PsnImageEncoding;
use PSN100\Image\PsnImageFingerprint;
use PSN100\Image\PsnImageType;

require_once __DIR__ . '/../../ImageProcessor.php';
require_once __DIR__ . '/../../ImageHashCalculator.php';

/**
 * Phase 2: groups indexed files that show the same picture and picks the best one.
 *
 * Only files that one and the same trophy, group or title has used over time (current row
 * plus its history) are compared, so icons of different trophies in a series (LEVEL 1 vs
 * LEVEL 2, bronze vs silver) are never matched however alike they look. Within such a
 * set, files must have the same width and height and pass the pixel comparison. Every
 * member is finally compared with the chosen canonical file directly, so a chain of
 * matches can never pull in a picture that differs from the one that is kept.
 * Only the work table is written.
 */
final class ImageMigrationClusterer
{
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

        $rows = $this->repository->decodedFiles($type);
        $entitySets = $this->repository->entityFileSets($type);
        ($this->output)(sprintf('  %s: %d items have used more than one file', $type->value, count($entitySets)));

        foreach ($entitySets as $index => $filenames) {
            $this->compareSet($filenames, $rows, $directory);

            if (($index + 1) % 10_000 === 0) {
                ($this->output)(sprintf(
                    '  %s: %d/%d items, %d pixel comparisons so far',
                    $type->value,
                    $index + 1,
                    count($entitySets),
                    $this->pixelComparisons,
                ));
            }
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
     * @param list<string> $filenames
     * @param array<string, array{id: int, width: int, height: int}> $rows
     */
    private function compareSet(array $filenames, array $rows, string $directory): void
    {
        $members = [];
        foreach ($filenames as $filename) {
            if (isset($rows[$filename])) {
                $members[] = ['filename' => $filename] + $rows[$filename];
            }
        }

        $count = count($members);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $members[$i];
                $b = $members[$j];

                if (
                    $a['width'] !== $b['width'] || $a['height'] !== $b['height']
                    || $this->find($a['id']) === $this->find($b['id'])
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
