<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use PDO;
use PDOException;
use PSN100\Image\PsnImageAnalysis;
use PSN100\Image\PsnImageType;

/**
 * Work table for the one-off migration of existing artwork (psn100_image_migration).
 *
 * The table is scratch space: indexing and clustering only write here and never touch
 * application tables or files.
 */
final readonly class ImageMigrationRepository
{
    public const string TABLE = 'psn100_image_migration';

    public function __construct(
        private PDO $database,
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
              `image_type` enum('title','group','trophy','reward')
                  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NOT NULL,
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
        $query->bindValue(':width', $fingerprint->width ?? 0, PDO::PARAM_INT);
        $query->bindValue(':height', $fingerprint->height ?? 0, PDO::PARAM_INT);
        $query->bindValue(':dhash', $fingerprint->dHash ?? '', PDO::PARAM_STR);
        $query->bindValue(':thumbnail', $analysis->thumbnail ?? '', PDO::PARAM_STR);
        $query->bindValue(':encoding', $fingerprint?->encoding->value ?? '', PDO::PARAM_STR);
        $query->bindValue(':byte_size', $fingerprint->byteSize ?? 0, PDO::PARAM_INT);
        $query->bindValue(':pixel_md5', $fingerprint->pixelMd5 ?? '', PDO::PARAM_STR);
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
     * Decoded files of one type, keyed by filename.
     *
     * @return array<string, array{id: int, width: int, height: int}>
     */
    public function decodedFiles(PsnImageType $type): array
    {
        $query = $this->database->prepare(
            'SELECT id, filename, width, height FROM psn100_image_migration
            WHERE image_type = :type AND decoded = 1'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        $files = [];
        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $files[(string) $row['filename']] = [
                'id' => (int) $row['id'],
                'width' => (int) $row['width'],
                'height' => (int) $row['height'],
            ];
        }

        return $files;
    }

    /**
     * For every trophy, group or title that has referenced more than one file over time
     * (current row plus history), the distinct filenames it used. Rewards have no history.
     *
     * @return list<list<string>>
     */
    public function entityFileSets(PsnImageType $type): array
    {
        $source = match ($type) {
            PsnImageType::Title => 'SELECT tt.np_communication_id AS np, \'\' AS grp, 0 AS ord, tt.icon_url AS filename
                FROM trophy_title tt
                UNION ALL
                SELECT tt.np_communication_id, \'\', 0, th.icon_url
                FROM trophy_title_history th JOIN trophy_title tt ON tt.id = th.trophy_title_id',
            PsnImageType::Group => 'SELECT tg.np_communication_id AS np, tg.group_id AS grp, 0 AS ord,
                    tg.icon_url AS filename
                FROM trophy_group tg
                UNION ALL
                SELECT tt.np_communication_id, gh.group_id, 0, gh.icon_url
                FROM trophy_group_history gh
                JOIN trophy_title_history th ON th.id = gh.title_history_id
                JOIN trophy_title tt ON tt.id = th.trophy_title_id',
            PsnImageType::Trophy => 'SELECT t.np_communication_id AS np, t.group_id AS grp, t.order_id AS ord,
                    t.icon_url AS filename
                FROM trophy t
                UNION ALL
                SELECT tt.np_communication_id, h.group_id, h.order_id, h.icon_url
                FROM trophy_history h
                JOIN trophy_title_history th ON th.id = h.title_history_id
                JOIN trophy_title tt ON tt.id = th.trophy_title_id',
            PsnImageType::Reward => null,
        };

        if ($source === null) {
            return [];
        }

        if ($this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $this->database->exec('SET SESSION group_concat_max_len = 1048576');
        }

        $rows = $this->database->prepare(
            "SELECT GROUP_CONCAT(DISTINCT filename) AS filenames FROM ({$source}) AS used
            WHERE filename IS NOT NULL AND filename <> '' AND filename <> '.png'
            GROUP BY np, grp, ord
            HAVING COUNT(DISTINCT filename) > 1"
        );
        $rows->execute();

        $sets = [];
        foreach ($rows as $row) {
            $filenames = array_values(array_unique(explode(',', (string) $row['filenames'])));
            sort($filenames);
            $sets[] = $filenames;
        }

        return $sets;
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

            $rows = $this->database->prepare(sprintf(
                'SELECT %1$s AS filename, COUNT(*) AS uses FROM %2$s WHERE %1$s IS NOT NULL GROUP BY %1$s',
                $column->column,
                $column->table,
            ));
            $rows->execute();
            foreach ($rows as $row) {
                $filename = (string) $row['filename'];
                $counts[$filename] = ($counts[$filename] ?? 0) + (int) $row['uses'];
            }
        }

        return $counts;
    }
}
