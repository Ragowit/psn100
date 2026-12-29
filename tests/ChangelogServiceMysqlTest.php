<?php

declare(strict_types=1);

use PSN100\ChangelogEntry;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogPaginator;
use PSN100\ChangelogService;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/MysqlTestDatabase.php';

final class ChangelogServiceMysqlTest extends TestCase
{
    public function testEveryTypeOfTheTableIsListedOrLeftOutOnPurpose(): void
    {
        $database = MysqlTestDatabase::connect();
        if ($database === null) {
            return;
        }

        $columnType = (string) $database->query(
            "SELECT column_type FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'psn100_change' AND column_name = 'change_type'"
        )->fetchColumn();
        preg_match_all("/'([A-Z_]+)'/", $columnType, $matches);
        $storedTypes = $matches[1];

        // The table can't hold UNKNOWN. A type that the code doesn't know would be missing from the changelog.
        $knownTypes = array_map(static fn (ChangelogEntryType $type): string => $type->value, ChangelogEntryType::cases());
        $knownTypes = array_values(array_diff($knownTypes, [ChangelogEntryType::UNKNOWN->value]));
        sort($storedTypes);
        sort($knownTypes);
        $this->assertSame($knownTypes, $storedTypes);

        $insert = $database->prepare(
            "INSERT INTO psn100_change (time, change_type, param_1) VALUES ('2026-01-01', :type, 1)"
        );
        foreach ($storedTypes as $type) {
            $insert->execute([':type' => $type]);
        }

        $service = new ChangelogService($database);
        $listedTypes = [];
        for ($page = 1; $page <= 3; $page++) {
            $changes = $service->getChanges(new ChangelogPaginator($page, $service->getTotalChangeCount(), 5));
            array_push(
                $listedTypes,
                ...array_map(static fn (ChangelogEntry $entry): string => $entry->getChangeTypeValue(), $changes)
            );
        }

        $this->assertSame(
            array_reverse(array_values(array_diff($storedTypes, ['GAME_RESCAN', 'GAME_VERSION']))),
            $listedTypes
        );
        $this->assertSame(count($listedTypes), $service->getTotalChangeCount());
    }
}
