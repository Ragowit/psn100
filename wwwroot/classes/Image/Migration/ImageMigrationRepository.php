<?php

declare(strict_types=1);

require_once __DIR__ . '/../PsnImageType.php';
require_once __DIR__ . '/../PsnImageAnalysis.php';
require_once __DIR__ . '/ImageReferenceColumn.php';

/**
 * Work table for the one-off migration of existing artwork (psn100_image_migration).
 *
 * The table is scratch space: indexing and clustering only write here and never touch
 * application tables or files.
 */
final readonly class ImageMigrationRepository
{
    public const string TABLE = 'psn100_image_migration';
    public const int PAGE_SIZE = 5000;

    public function __construct(
        final private PDO $database,
    ) {
    }

    public function database(): PDO
    {
        return $this->database;
    }

    public function ensureTable(): void
    {
        if ($this->database->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return;
        }

        $this->database->exec(
            "CREATE TABLE IF NOT EXISTS `psn100_image_migration` (
              `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
              `image_type` enum('title','group','trophy','reward') CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
              `filename` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
              `decoded` tinyint(1) NOT NULL,
              `width` smallint UNSIGNED NOT NULL DEFAULT '0',
              `height` smallint UNSIGNED NOT NULL DEFAULT '0',
              `dhash` char(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
              `thumbnail` varchar(384) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
              `encoding` varchar(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
              `byte_size` int UNSIGNED NOT NULL DEFAULT '0',
              `pixel_md5` char(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT '',
              `cluster_root` bigint UNSIGNED DEFAULT NULL,
              `canonical_filename` varchar(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
              `comparison` varchar(80) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `u_type_filename` (`image_type`,`filename`),
              KEY `idx_type_dims` (`image_type`,`width`,`height`),
              KEY `idx_cluster_root` (`cluster_root`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }

    public function tableExists(string $table): bool
    {
        try {
            $this->database->query(sprintf('SELECT 1 FROM %s LIMIT 1', $table));

            return true;
        } catch (PDOException) {
            return false;
        }
    }

    /**
     * @return array<string, true>
     */
    public function indexedFilenames(PsnImageType $type): array
    {
        $query = $this->database->prepare('SELECT filename FROM psn100_image_migration WHERE image_type = :type');
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        $filenames = [];
        while (($filename = $query->fetchColumn()) !== false) {
            $filenames[(string) $filename] = true;
        }

        return $filenames;
    }

    public function insert(PsnImageType $type, string $filename, ?PsnImageAnalysis $analysis): void
    {
        $query = $this->database->prepare(
            'INSERT INTO psn100_image_migration
                (image_type, filename, decoded, width, height, dhash, thumbnail, encoding, byte_size, pixel_md5)
            VALUES
                (:type, :filename, :decoded, :width, :height, :dhash, :thumbnail, :encoding, :byte_size, :pixel_md5)'
        );
        $fingerprint = $analysis?->fingerprint;
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->bindValue(':filename', $filename, PDO::PARAM_STR);
        $query->bindValue(':decoded', $analysis === null ? 0 : 1, PDO::PARAM_INT);
        $query->bindValue(':width', $fingerprint?->width ?? 0, PDO::PARAM_INT);
        $query->bindValue(':height', $fingerprint?->height ?? 0, PDO::PARAM_INT);
        $query->bindValue(':dhash', $fingerprint?->dHash ?? '', PDO::PARAM_STR);
        $query->bindValue(':thumbnail', $analysis?->thumbnail ?? '', PDO::PARAM_STR);
        $query->bindValue(':encoding', $fingerprint?->encoding->value ?? '', PDO::PARAM_STR);
        $query->bindValue(':byte_size', $fingerprint?->byteSize ?? 0, PDO::PARAM_INT);
        $query->bindValue(':pixel_md5', $fingerprint?->pixelMd5 ?? '', PDO::PARAM_STR);
        $query->execute();
    }

    public function resetClusters(PsnImageType $type): void
    {
        $query = $this->database->prepare(
            'UPDATE psn100_image_migration
            SET cluster_root = NULL, canonical_filename = NULL, comparison = NULL
            WHERE image_type = :type'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Streams decoded rows of one type ordered by dimensions and one 16-bit band of the
     * difference hash, so rows sharing that band arrive next to each other.
     *
     * Rows are read in buffered pages (keyset pagination) instead of one unbuffered result:
     * the caller runs slow pixel comparisons between rows, and an unbuffered result held
     * open that long makes MySQL drop the connection (net_write_timeout).
     *
     * @return iterable<array{id: int, filename: string, width: int, height: int, dhash: string, thumbnail: string}>
     */
    public function streamByBand(PsnImageType $type, int $band, int $pageSize = self::PAGE_SIZE): iterable
    {
        if ($pageSize < 1) {
            throw new InvalidArgumentException('Page size must be positive.');
        }

        $start = $band * 4 + 1;
        $first = $this->database->prepare(
            'SELECT id, filename, width, height, dhash, thumbnail, SUBSTR(dhash, :start, 4) AS band_key
            FROM psn100_image_migration
            WHERE image_type = :type AND decoded = 1
            ORDER BY width, height, band_key, id
            LIMIT :limit'
        );
        $next = $this->database->prepare(
            'SELECT id, filename, width, height, dhash, thumbnail, SUBSTR(dhash, :start, 4) AS band_key
            FROM psn100_image_migration
            WHERE image_type = :type AND decoded = 1
              AND (width > :w1
                OR (width = :w2 AND height > :h1)
                OR (width = :w3 AND height = :h2 AND SUBSTR(dhash, :start2, 4) > :k1)
                OR (width = :w4 AND height = :h3 AND SUBSTR(dhash, :start3, 4) = :k2 AND id > :id))
            ORDER BY width, height, band_key, id
            LIMIT :limit'
        );

        $last = null;
        do {
            $query = $last === null ? $first : $next;
            $query->bindValue(':type', $type->value, PDO::PARAM_STR);
            $query->bindValue(':start', $start, PDO::PARAM_INT);
            $query->bindValue(':limit', $pageSize, PDO::PARAM_INT);
            if ($last !== null) {
                foreach ([':w1', ':w2', ':w3', ':w4'] as $name) {
                    $query->bindValue($name, $last['width'], PDO::PARAM_INT);
                }
                foreach ([':h1', ':h2', ':h3'] as $name) {
                    $query->bindValue($name, $last['height'], PDO::PARAM_INT);
                }
                $query->bindValue(':start2', $start, PDO::PARAM_INT);
                $query->bindValue(':start3', $start, PDO::PARAM_INT);
                $query->bindValue(':k1', $last['band_key'], PDO::PARAM_STR);
                $query->bindValue(':k2', $last['band_key'], PDO::PARAM_STR);
                $query->bindValue(':id', $last['id'], PDO::PARAM_INT);
            }

            $query->execute();
            $rows = $query->fetchAll(PDO::FETCH_ASSOC);
            $query->closeCursor();

            foreach ($rows as $row) {
                $last = [
                    'id' => (int) $row['id'],
                    'width' => (int) $row['width'],
                    'height' => (int) $row['height'],
                    'band_key' => (string) $row['band_key'],
                ];

                yield [
                    'id' => (int) $row['id'],
                    'filename' => (string) $row['filename'],
                    'width' => (int) $row['width'],
                    'height' => (int) $row['height'],
                    'dhash' => (string) $row['dhash'],
                    'thumbnail' => (string) $row['thumbnail'],
                ];
            }
        } while (count($rows) === $pageSize);
    }

    /**
     * @param array<int, int> $rootById
     */
    public function saveClusterRoots(array $rootById): void
    {
        $query = $this->database->prepare('UPDATE psn100_image_migration SET cluster_root = :root WHERE id = :id');
        foreach ($rootById as $id => $root) {
            $query->bindValue(':root', $root, PDO::PARAM_INT);
            $query->bindValue(':id', $id, PDO::PARAM_INT);
            $query->execute();
        }
    }

    /**
     * @return iterable<list<array{id: int, filename: string, encoding: string, byte_size: int}>>
     */
    public function streamClusters(PsnImageType $type): iterable
    {
        $query = $this->database->prepare(
            'SELECT id, filename, encoding, byte_size, cluster_root
            FROM psn100_image_migration
            WHERE image_type = :type AND cluster_root IS NOT NULL
            ORDER BY cluster_root, id'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        $cluster = [];
        $currentRoot = null;
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $root = (int) $row['cluster_root'];
            if ($currentRoot !== null && $root !== $currentRoot) {
                yield $cluster;
                $cluster = [];
            }

            $currentRoot = $root;
            $cluster[] = [
                'id' => (int) $row['id'],
                'filename' => (string) $row['filename'],
                'encoding' => (string) $row['encoding'],
                'byte_size' => (int) $row['byte_size'],
            ];
        }

        if ($cluster !== []) {
            yield $cluster;
        }
    }

    public function setCanonical(int $id, ?int $clusterRoot, string $canonicalFilename, ?string $comparison): void
    {
        $query = $this->database->prepare(
            'UPDATE psn100_image_migration
            SET cluster_root = :root, canonical_filename = :canonical, comparison = :comparison
            WHERE id = :id'
        );
        $query->bindValue(':root', $clusterRoot, $clusterRoot === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $query->bindValue(':canonical', $canonicalFilename, PDO::PARAM_STR);
        $query->bindValue(':comparison', $comparison, $comparison === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $query->bindValue(':id', $id, PDO::PARAM_INT);
        $query->execute();
    }

    public function finalizeSingletons(PsnImageType $type): void
    {
        $query = $this->database->prepare(
            'UPDATE psn100_image_migration SET canonical_filename = filename
            WHERE image_type = :type AND canonical_filename IS NULL'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Number of rows that will be pointed at another file.
     */
    public function countVariants(PsnImageType $type): int
    {
        $query = $this->database->prepare(
            'SELECT COUNT(*) FROM psn100_image_migration
            WHERE image_type = :type AND canonical_filename IS NOT NULL AND canonical_filename <> filename'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    public function countUnclustered(PsnImageType $type): int
    {
        $query = $this->database->prepare(
            'SELECT COUNT(*) FROM psn100_image_migration WHERE image_type = :type AND canonical_filename IS NULL'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    public function countIndexed(PsnImageType $type): int
    {
        $query = $this->database->prepare('SELECT COUNT(*) FROM psn100_image_migration WHERE image_type = :type');
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * Current (non-history) references per filename, used to prefer the file most in use
     * when two variants are equally good.
     *
     * @return array<string, int>
     */
    public function currentReferenceCounts(PsnImageType $type): array
    {
        $counts = [];
        foreach (ImageReferenceColumn::forType($type) as $column) {
            if ($column->isHistory) {
                continue;
            }

            $rows = $this->database->query(sprintf(
                'SELECT %1$s AS filename, COUNT(*) AS uses FROM %2$s WHERE %1$s IS NOT NULL GROUP BY %1$s',
                $column->column,
                $column->table,
            ));
            foreach ($rows as $row) {
                $filename = (string) $row['filename'];
                $counts[$filename] = ($counts[$filename] ?? 0) + (int) $row['uses'];
            }
        }

        return $counts;
    }
}
