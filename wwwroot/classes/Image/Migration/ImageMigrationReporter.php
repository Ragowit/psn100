<?php

declare(strict_types=1);

namespace PSN100\Image\Migration;

use PDO;
use PSN100\Image\PsnImageType;

/**
 * Summarises the work table and writes an HTML page for visually checking merges:
 * a random sample plus the merges closest to the thresholds.
 */
final readonly class ImageMigrationReporter
{
    /**
     * @param \Closure(string): void $output
     */
    public function __construct(
        private ImageMigrationRepository $repository,
        private \Closure $output,
        private string $publicBaseUrl = 'https://psn100.net/img/',
    ) {
    }

    /**
     * @param list<PsnImageType> $types
     */
    public function report(array $types, ?string $htmlPath, int $sampleSize): void
    {
        $database = $this->repository->database();
        $sections = [];

        foreach ($types as $type) {
            $query = $database->prepare(
                "SELECT
                    COUNT(*) AS files,
                    SUM(CASE WHEN decoded = 0 THEN 1 ELSE 0 END) AS undecodable,
                    SUM(CASE WHEN canonical_filename IS NULL THEN 1 ELSE 0 END) AS unclustered,
                    SUM(CASE WHEN canonical_filename <> filename THEN 1 ELSE 0 END) AS variants,
                    SUM(CASE WHEN canonical_filename <> filename THEN byte_size ELSE 0 END) AS variant_bytes,
                    COUNT(DISTINCT CASE WHEN canonical_filename <> filename THEN canonical_filename END) AS clusters
                FROM psn100_image_migration WHERE image_type = :type"
            );
            $query->bindValue(':type', $type->value, PDO::PARAM_STR);
            $query->execute();
            $row = $query->fetch(PDO::FETCH_ASSOC) ?: [];

            ($this->output)(sprintf(
                '  %-7s files=%d undecodable=%d unclustered=%d merged-clusters=%d variants=%d variant-GB=%.2f',
                $type->value,
                (int) ($row['files'] ?? 0),
                (int) ($row['undecodable'] ?? 0),
                (int) ($row['unclustered'] ?? 0),
                (int) ($row['clusters'] ?? 0),
                (int) ($row['variants'] ?? 0),
                ((int) ($row['variant_bytes'] ?? 0)) / 1e9,
            ));

            $encodings = $database->prepare(
                "SELECT encoding, COUNT(*) AS files FROM psn100_image_migration
                WHERE image_type = :type AND canonical_filename <> filename GROUP BY encoding ORDER BY files DESC"
            );
            $encodings->bindValue(':type', $type->value, PDO::PARAM_STR);
            $encodings->execute();
            $parts = array_map(
                static fn (array $encoding): string => $encoding['encoding'] . '=' . $encoding['files'],
                $encodings->fetchAll(PDO::FETCH_ASSOC),
            );
            ($this->output)('          variants by format: ' . ($parts === [] ? '-' : implode(' ', $parts)));

            $detached = $database->prepare(
                'SELECT COUNT(*) FROM psn100_image_migration WHERE image_type = :type AND cluster_root IS NULL AND '
                . 'comparison IS NOT NULL'
            );
            $detached->bindValue(':type', $type->value, PDO::PARAM_STR);
            $detached->execute();
            ($this->output)('          kept apart after final check: ' . (int) $detached->fetchColumn());

            if ($htmlPath !== null) {
                $sections[] = $this->htmlSection($type, $sampleSize);
            }
        }

        if ($htmlPath !== null) {
            file_put_contents($htmlPath, $this->htmlPage($sections));
            ($this->output)('  wrote ' . $htmlPath);
        }
    }

    private function htmlSection(PsnImageType $type, int $sampleSize): string
    {
        $database = $this->repository->database();
        $query = $database->prepare(
            'SELECT filename, canonical_filename, encoding, byte_size, width, height, comparison
            FROM psn100_image_migration
            WHERE image_type = :type AND canonical_filename <> filename'
        );
        $query->bindValue(':type', $type->value, PDO::PARAM_STR);
        $query->execute();
        $variants = $query->fetchAll(PDO::FETCH_ASSOC);

        usort($variants, static fn (array $a, array $b): int => self::blockScore($b) <=> self::blockScore($a));
        $closest = array_slice($variants, 0, $sampleSize);
        $rest = array_slice($variants, $sampleSize);
        shuffle($rest);
        $random = array_slice($rest, 0, $sampleSize);

        $html = sprintf('<h2>%s</h2>', htmlspecialchars($type->value));
        $html .= '<h3>Closest to the thresholds</h3>' . $this->rows($type, $closest);
        $html .= '<h3>Random sample</h3>' . $this->rows($type, $random);

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $variants
     */
    private function rows(PsnImageType $type, array $variants): string
    {
        $html = '<table><tr><th>Kept (canonical)</th><th>Merged variant</th><th>Details</th></tr>';
        foreach ($variants as $variant) {
            $html .= sprintf(
                '<tr><td><img src="%1$s%2$s/%3$s" loading="lazy"><br>%3$s</td><td><img src="%1$s%2$s/%4$s" '
                . 'loading="lazy"><br>%4$s</td><td>%5$s %6$d B %7$dx%8$d<br>%9$s</td></tr>',
                htmlspecialchars($this->publicBaseUrl),
                htmlspecialchars($type->value),
                htmlspecialchars((string) $variant['canonical_filename']),
                htmlspecialchars((string) $variant['filename']),
                htmlspecialchars((string) $variant['encoding']),
                (int) $variant['byte_size'],
                (int) $variant['width'],
                (int) $variant['height'],
                htmlspecialchars((string) ($variant['comparison'] ?? '')),
            );
        }

        return $html . '</table>';
    }

    /**
     * @param list<string> $sections
     */
    private function htmlPage(array $sections): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>PSN100 image merge check</title>'
            . '<style>body{font-family:sans-serif;background:#222;color:#ddd}'
            . 'td{padding:6px;vertical-align:top;font-size:12px}'
            . 'img{max-width:240px;background:repeating-conic-gradient(#555 0 25%,#777 0 50%) 0 0/16px 16px}'
            . '</style></head><body>'
            . '<h1>PSN100 image merge check</h1>' . implode('', $sections) . '</body></html>';
    }

    /**
     * @param array<string, mixed> $variant
     */
    private static function blockScore(array $variant): float
    {
        if (preg_match('/block=([0-9.]+)\/([0-9.]+)/', (string) ($variant['comparison'] ?? ''), $matches) !== 1) {
            return 0.0;
        }

        return min((float) $matches[1], (float) $matches[2]);
    }
}
