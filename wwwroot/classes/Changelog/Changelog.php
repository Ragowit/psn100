<?php

declare(strict_types=1);

namespace PSN100\Changelog;

use PDO;
use PSN100\ChangelogEntryType;
use PSN100\Paginator;

/**
 * What has been done with the games, such as merges and new statuses. ChangelogWriter adds the entries.
 */
final readonly class Changelog
{
    private const int PAGE_SIZE = 50;

    public function __construct(private PDO $database)
    {
    }

    public function paginate(int $page, int $pageSize = self::PAGE_SIZE): Paginator
    {
        $query = $this->database->prepare('SELECT COUNT(*) FROM psn100_change WHERE ' . self::listedTypesSql());
        $query->execute();

        return new Paginator($page, (int) $query->fetchColumn(), $pageSize);
    }

    /**
     * @return list<ChangelogEntry> the entries of a page, the latest first
     */
    public function getEntries(Paginator $paginator): array
    {
        $listedTypes = self::listedTypesSql();
        $columns = ChangelogEntry::COLUMNS;

        // Find the page's changes first, so that texts and games are only read for the rows shown. Many changes
        // are made in the same second; the ID keeps their order, and thereby the pages, stable.
        $query = $this->database->prepare(
            <<<SQL
            SELECT {$columns}
            FROM (
                SELECT id
                FROM psn100_change
                WHERE {$listedTypes}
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

        return array_map(ChangelogEntry::fromRow(...), array_values($query->fetchAll(PDO::FETCH_ASSOC)));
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

        return "change_type IN ('" . implode("', '", array_column($types, 'value')) . "')";
    }
}
