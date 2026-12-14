<?php

declare(strict_types=1);

require_once __DIR__ . '/../../TrophyImageDirectories.php';
require_once __DIR__ . '/../PsnImageAnalyzer.php';
require_once __DIR__ . '/../PsnImageRegistry.php';
require_once __DIR__ . '/ImageMigrationRepository.php';
require_once __DIR__ . '/ImageMigrationIndexer.php';
require_once __DIR__ . '/ImageMigrationClusterer.php';
require_once __DIR__ . '/ImageMigrationApplier.php';
require_once __DIR__ . '/ImageMigrationQuarantine.php';
require_once __DIR__ . '/ImageMigrationHistoryPruner.php';
require_once __DIR__ . '/ImageMigrationReporter.php';

/**
 * CLI for the one-off migration of existing PSN artwork to the image registry.
 *
 * Phases, in order:
 *   index              fingerprint every file (work table only)
 *   cluster            group variants of the same picture and pick the best (work table only)
 *   report             counts plus an HTML page for spot checks (read-only)
 *   apply              back up and repoint references, fill the registry      (needs --apply)
 *   quarantine         move unreferenced files out of public_html              (needs --apply)
 *   prune-history      delete snapshots identical to their predecessor         (needs --apply)
 *   restore-quarantine move quarantined files back                             (needs --apply)
 *   rollback-sql       print SQL that restores references from the backups
 *
 * Without --apply every writing phase only reports what it would do.
 */
final class ImageMigrationCommand
{
    public const string USAGE = <<<'TXT'
        Usage: php image_migration.php <phase> [options]
          phases:  status | index | cluster | report | apply | quarantine | prune-history
                   | restore-quarantine | rollback-sql
          --type=title,group,trophy,reward   limit to some image types (default: all)
          --apply                            perform the changes (default: dry run)
          --limit=N                          index at most N new files / check N titles
          --shard=I/N                        index: only files where crc32(name) % N == I
          --img-root=/path/img/              image root (default: production)
          --quarantine-dir=/path/            default /home/psn100/image-quarantine/
          --html=/path/report.html           report: write a spot-check page
          --sample=N                         report: merges per list in the page (default 50)
        TXT;

    private const string DEFAULT_QUARANTINE_DIR = '/home/psn100/image-quarantine/';

    /** @var \Closure(string): void */
    private readonly \Closure $output;

    /**
     * @param null|\Closure(string): void $output
     */
    public function __construct(
        private readonly PDO $database,
        ?\Closure $output = null,
    ) {
        $this->output = $output ?? static function (string $line): void {
            fwrite(STDOUT, $line . PHP_EOL);
        };
    }

    /**
     * @param list<string> $arguments argv without the script name
     */
    public function run(array $arguments): int
    {
        $phase = $arguments[0] ?? '';
        $options = $this->parseOptions(array_slice($arguments, 1));

        $types = $this->types($options['type'] ?? null);
        $apply = isset($options['apply']);
        $limit = isset($options['limit']) ? max(1, (int) $options['limit']) : null;
        $directories = $this->directories($options['img-root'] ?? null);
        $quarantineDir = rtrim($options['quarantine-dir'] ?? self::DEFAULT_QUARANTINE_DIR, '/') . '/';

        $repository = new ImageMigrationRepository($this->database);
        $analyzer = new PsnImageAnalyzer();

        if ($phase === 'rollback-sql') {
            // Plain SQL only, so the output can be piped straight into mysql.
            $this->say(rtrim((new ImageMigrationApplier(
                $repository,
                new PsnImageRegistry($this->database),
                $this->output,
            ))->rollbackSql()));

            return 0;
        }

        $this->say(sprintf('== image migration: %s%s (%s)', $phase, $apply ? ' --apply' : '', date('Y-m-d H:i:s T')));

        if (!in_array($phase, ['restore-quarantine', 'prune-history'], true)) {
            $repository->ensureTable();
        }

        switch ($phase) {
            case 'status':
                foreach ($types as $type) {
                    $this->say(sprintf(
                        '  %-7s indexed=%d unclustered=%d variants=%d',
                        $type->value,
                        $repository->countIndexed($type),
                        $repository->countUnclustered($type),
                        $repository->countVariants($type),
                    ));
                }
                break;

            case 'index':
                $indexer = new ImageMigrationIndexer($repository, $analyzer, $this->output);
                [$shardIndex, $shardCount] = $this->shard($options['shard'] ?? null);
                foreach ($types as $type) {
                    $result = $indexer->index($type, $directories[$type->value], $limit, $shardIndex, $shardCount);
                    $this->say(sprintf(
                        '  %s: indexed=%d undecodable=%d already-indexed=%d',
                        $type->value,
                        $result['indexed'],
                        $result['undecodable'],
                        $result['skipped'],
                    ));
                }
                break;

            case 'cluster':
                $clusterer = new ImageMigrationClusterer($repository, $analyzer, $this->output);
                foreach ($types as $type) {
                    $result = $clusterer->cluster($type, $directories[$type->value]);
                    $this->say(sprintf(
                        '  %s: merged-clusters=%d variants=%d kept-apart=%d pixel-comparisons=%d',
                        $type->value,
                        $result['clusters'],
                        $result['variants'],
                        $result['detached'],
                        $result['pixel_comparisons'],
                    ));
                }
                break;

            case 'report':
                (new ImageMigrationReporter($repository, $this->output))->report(
                    $types,
                    $options['html'] ?? null,
                    max(1, (int) ($options['sample'] ?? 50)),
                );
                break;

            case 'apply':
                $applier = new ImageMigrationApplier($repository, new PsnImageRegistry($this->database), $this->output);
                foreach ($types as $type) {
                    // Registry first: scans that run meanwhile already resolve variants
                    // to the canonical file before the references are switched.
                    $registry = $applier->fillRegistry($type, $apply);
                    $applier->applyReferences($type, $apply);
                    $this->say(sprintf(
                        '  %s: registry %s %d images, %d variants',
                        $type->value,
                        $apply ? 'filled with' : 'would get',
                        $registry['images'],
                        $registry['variants'],
                    ));
                }
                break;

            case 'quarantine':
                $quarantine = new ImageMigrationQuarantine($repository, $this->output);
                foreach ($types as $type) {
                    $quarantine->quarantine($type, $directories[$type->value], $quarantineDir, $apply);
                }
                break;

            case 'restore-quarantine':
                (new ImageMigrationQuarantine($repository, $this->output))->restore($quarantineDir, $directories, $apply);
                break;

            case 'prune-history':
                (new ImageMigrationHistoryPruner($this->database, $this->output))->prune($apply, $limit);
                break;

            default:
                $this->say(self::USAGE);

                return 2;
        }

        if (!$apply && in_array($phase, ['apply', 'quarantine', 'prune-history', 'restore-quarantine'], true)) {
            $this->say('  dry run: nothing was changed (add --apply to perform)');
        }

        $this->say('== done ' . date('Y-m-d H:i:s T'));

        return 0;
    }

    /**
     * @param list<string> $arguments
     * @return array<string, string>
     */
    private function parseOptions(array $arguments): array
    {
        $options = [];
        foreach ($arguments as $argument) {
            if (!str_starts_with($argument, '--')) {
                throw new InvalidArgumentException(sprintf('Unexpected argument "%s".', $argument));
            }

            [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, '');
            $options[$name] = $value;
        }

        return $options;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function shard(?string $option): array
    {
        if ($option === null || $option === '') {
            return [0, 1];
        }

        if (preg_match('/^(\d+)\/(\d+)$/', $option, $matches) !== 1 || (int) $matches[2] < 1 || (int) $matches[1] >= (int) $matches[2]) {
            throw new InvalidArgumentException(sprintf('Invalid --shard "%s"; expected I/N with 0 <= I < N.', $option));
        }

        return [(int) $matches[1], (int) $matches[2]];
    }

    /**
     * @return list<PsnImageType>
     */
    private function types(?string $option): array
    {
        if ($option === null || $option === '') {
            return PsnImageType::cases();
        }

        return array_map(static function (string $value): PsnImageType {
            return PsnImageType::tryFrom(trim($value))
                ?? throw new InvalidArgumentException(sprintf('Unknown image type "%s".', $value));
        }, explode(',', $option));
    }

    /**
     * @return array<string, string>
     */
    private function directories(?string $imageRoot): array
    {
        if ($imageRoot !== null && $imageRoot !== '') {
            $root = rtrim($imageRoot, '/') . '/';

            return array_combine(
                array_map(static fn (PsnImageType $type): string => $type->value, PsnImageType::cases()),
                array_map(static fn (PsnImageType $type): string => $root . $type->value . '/', PsnImageType::cases()),
            );
        }

        $production = TrophyImageDirectories::productionDefault();

        return [
            PsnImageType::Title->value => $production->title,
            PsnImageType::Group->value => $production->group,
            PsnImageType::Trophy->value => $production->trophy,
            PsnImageType::Reward->value => $production->reward,
        ];
    }

    private function say(string $line): void
    {
        ($this->output)($line);
    }
}
