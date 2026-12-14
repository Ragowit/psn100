<?php

declare(strict_types=1);

require_once __DIR__ . '/../PsnImageRegistry.php';
require_once __DIR__ . '/../PsnImageFingerprint.php';
require_once __DIR__ . '/../PsnImageEncoding.php';
require_once __DIR__ . '/ImageMigrationRepository.php';
require_once __DIR__ . '/ImageReferenceColumn.php';

/**
 * Phase 3: points every reference at the canonical file and fills the image registry.
 *
 * Before the first update of a column, the rows that will change are copied into a
 * backup table (primary key + old filename), which rollbackSql() turns back into
 * UPDATE statements. Updates run in primary-key chunks so no statement locks a whole
 * history table. Without $apply nothing is written and only counts are returned.
 */
final readonly class ImageMigrationApplier
{
    private const int CHUNK_SIZE = 20_000;
    private const int REGISTRY_BATCH = 1_000;

    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        final private ImageMigrationRepository $repository,
        final private PsnImageRegistry $registry,
        final private \Closure $output,
    ) {
    }

    /**
     * @return array<string, int> Rows to change (dry run) or changed, per table.column.
     */
    public function applyReferences(PsnImageType $type, bool $apply): array
    {
        $this->requireClustered($type);

        $result = [];
        foreach (ImageReferenceColumn::forType($type) as $column) {
            $label = $column->table . '.' . $column->column;
            $result[$label] = $apply ? $this->updateColumn($column) : $this->countAffected($column);
            ($this->output)(sprintf('  %s: %s %d rows', $label, $apply ? 'updated' : 'would update', $result[$label]));
        }

        return $result;
    }

    /**
     * Registers every canonical file and maps every variant's pixel hash to it.
     *
     * @return array{images: int, variants: int}
     */
    public function fillRegistry(PsnImageType $type, bool $apply): array
    {
        $this->requireClustered($type);
        $database = $this->repository->database();
        $query = $database->prepare(
            'SELECT m.pixel_md5, m.canonical_filename, c.width, c.height, c.dhash, c.encoding, c.byte_size, c.pixel_md5 AS canonical_md5
            FROM psn100_image_migration m
            JOIN psn100_image_migration c ON c.image_type = m.image_type AND c.filename = m.canonical_filename
            WHERE m.image_type = :type AND m.decoded = 1
            ORDER BY m.id'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();

        $images = [];
        $variants = 0;
        if ($apply) {
            $database->beginTransaction();
        }

        while (($row = $query->fetch(PDO::FETCH_ASSOC)) !== false) {
            $canonical = (string) $row['canonical_filename'];
            $variants++;

            if (!$apply) {
                $images[$canonical] = true;
                continue;
            }

            if (!isset($images[$canonical])) {
                $images[$canonical] = true;
                $this->registry->registerImage($type, $canonical, new PsnImageFingerprint(
                    (int) $row['width'],
                    (int) $row['height'],
                    PsnImageEncoding::tryFrom((string) $row['encoding']) ?? PsnImageEncoding::Other,
                    (string) $row['canonical_md5'],
                    (string) $row['dhash'],
                    (int) $row['byte_size'],
                ));
            }

            // Overrides mappings that scans created before the migration chose a file.
            $this->registry->assignVariant($type, (string) $row['pixel_md5'], $canonical);

            if ($variants % self::REGISTRY_BATCH === 0) {
                $database->commit();
                $database->beginTransaction();
            }
        }

        if ($apply) {
            $database->commit();
        }

        return ['images' => count($images), 'variants' => $variants];
    }

    /**
     * SQL that restores every backed-up reference to its value before the migration.
     */
    public function rollbackSql(): string
    {
        $statements = [];
        foreach (ImageReferenceColumn::all() as $column) {
            $join = implode(' AND ', array_map(
                static fn (string $key): string => sprintf('t.%1$s = b.%1$s', $key),
                $column->primaryKey,
            ));
            $statements[] = sprintf(
                'UPDATE %1$s t JOIN %2$s b ON %3$s SET t.%4$s = b.%4$s;',
                $column->table,
                $column->backupTable(),
                $join,
                $column->column,
            );
        }

        return implode("\n", $statements) . "\n";
    }

    private function requireClustered(PsnImageType $type): void
    {
        if ($this->repository->countUnclustered($type) > 0) {
            throw new RuntimeException(sprintf('Run the index and cluster phases for "%s" first.', $type->value));
        }
    }

    private function countAffected(ImageReferenceColumn $column): int
    {
        $query = $this->repository->database()->prepare(sprintf(
            'SELECT COUNT(*) FROM %s WHERE %s IN (%s)',
            $column->table,
            $column->column,
            $this->variantSubquery(),
        ));
        $query->bindValue(':type', $column->type->value, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    private function updateColumn(ImageReferenceColumn $column): int
    {
        $database = $this->repository->database();
        $this->backup($column);

        [$minimum, $maximum] = $this->keyRange($column);
        if ($minimum === null || $maximum === null) {
            return 0;
        }

        $update = $database->prepare(sprintf(
            'UPDATE %1$s
            SET %2$s = (
                SELECT m.canonical_filename FROM psn100_image_migration m
                WHERE m.image_type = :type_value AND m.filename = %1$s.%2$s
            )
            WHERE %3$s BETWEEN :low AND :high AND %2$s IN (%4$s)',
            $column->table,
            $column->column,
            $column->chunkColumn(),
            $this->variantSubquery(),
        ));

        $updated = 0;
        for ($low = $minimum; $low <= $maximum; $low += self::CHUNK_SIZE) {
            $update->bindValue(':type_value', $column->type->value, PDO::PARAM_STR);
            $update->bindValue(':type', $column->type->value, PDO::PARAM_STR);
            $update->bindValue(':low', $low, PDO::PARAM_INT);
            $update->bindValue(':high', $low + self::CHUNK_SIZE - 1, PDO::PARAM_INT);
            $update->execute();
            $updated += $update->rowCount();
        }

        return $updated;
    }

    private function backup(ImageReferenceColumn $column): void
    {
        $table = $column->backupTable();
        if ($this->repository->tableExists($table)) {
            ($this->output)(sprintf('  backup %s already exists; keeping it', $table));

            return;
        }

        $query = $this->repository->database()->prepare(sprintf(
            'CREATE TABLE %1$s AS SELECT %2$s, %3$s FROM %4$s WHERE %3$s IN (%5$s)',
            $table,
            implode(', ', $column->primaryKey),
            $column->column,
            $column->table,
            $this->variantSubquery(),
        ));
        $query->bindValue(':type', $column->type->value, PDO::PARAM_STR);
        $query->execute();
        ($this->output)(sprintf('  backup %s created', $table));
    }

    /**
     * @return array{0: ?int, 1: ?int}
     */
    private function keyRange(ImageReferenceColumn $column): array
    {
        $row = $this->repository->database()->query(sprintf(
            'SELECT MIN(%1$s) AS low, MAX(%1$s) AS high FROM %2$s',
            $column->chunkColumn(),
            $column->table,
        ))->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row) || $row['low'] === null) {
            return [null, null];
        }

        return [(int) $row['low'], (int) $row['high']];
    }

    private function variantSubquery(): string
    {
        return 'SELECT filename FROM psn100_image_migration
            WHERE image_type = :type AND canonical_filename IS NOT NULL AND canonical_filename <> filename';
    }
}
