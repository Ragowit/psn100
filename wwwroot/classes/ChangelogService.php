<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class ChangelogService
{
    public const int PAGE_SIZE = 50;

    public function __construct(private PDO $database)
    {
    }

    public function getTotalChangeCount(): int
    {
        $listedTypes = self::listedTypesSql();

        $query = $this->database->prepare(
            "SELECT COUNT(*) FROM psn100_change WHERE change_type IN ({$listedTypes})"
        );
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * @return array<int, ChangelogEntry>
     */
    public function getChanges(ChangelogPaginator $paginator): array
    {
        $listedTypes = self::listedTypesSql();

        // Find the page's changes first, so that texts and games are only read for the rows shown. Many changes
        // are made in the same second; the ID keeps their order, and thereby the pages, stable.
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                c.time,
                c.change_type,
                c.param_1,
                c.param_2,
                c.extra,
                tt1.name AS param_1_name,
                tt1.platform AS param_1_platform,
                ttm1.region AS param_1_region,
                tt2.name AS param_2_name,
                tt2.platform AS param_2_platform
            FROM (
                SELECT id
                FROM psn100_change
                WHERE change_type IN ({$listedTypes})
                ORDER BY time DESC, id DESC
                LIMIT :limit OFFSET :offset
            ) page
            JOIN psn100_change c ON c.id = page.id
            LEFT JOIN trophy_title tt1 ON tt1.id = c.param_1
            LEFT JOIN trophy_title_meta ttm1 ON ttm1.np_communication_id = tt1.np_communication_id
            LEFT JOIN trophy_title tt2 ON tt2.id = c.param_2
            ORDER BY c.time DESC, c.id DESC
            SQL
        );
        $query->bindValue(':offset', $paginator->getOffset(), PDO::PARAM_INT);
        $query->bindValue(':limit', $paginator->getLimit(), PDO::PARAM_INT);
        $query->execute();

        return array_map(ChangelogEntry::fromArray(...), $query->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * The listed types are named one by one, because MySQL can find those in the index on change_type and time.
     * With NOT IN and the few types that are left out, it would read every change.
     */
    private static function listedTypesSql(): string
    {
        $types = array_filter(
            ChangelogEntryType::cases(),
            static fn (ChangelogEntryType $type): bool => $type->isListed()
        );

        return implode(', ', array_map(static fn (ChangelogEntryType $type): string => "'{$type->value}'", $types));
    }
}
