<?php

declare(strict_types=1);

use PSN100\ChangelogEntry;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogService;
use PSN100\Paginator;

require_once __DIR__ . '/MysqlTestCase.php';

final class ChangelogServiceTest extends MysqlTestCase
{
    private ChangelogService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ChangelogService($this->database);
    }

    public function testGetChangesLoadsTheRegionOfTheChangedGame(): void
    {
        $this->fixture->addGame('NPWR00001_00', ['id' => 1, 'name' => 'Parent Game'], ['region' => 'US']);
        $this->fixture->addGame('NPWR00002_00', ['id' => 2, 'name' => 'Child Game'], ['region' => 'EU']);
        $this->addChange('2024-01-01', 'GAME_MERGE', 2, 1);

        $entries = $this->service->getChanges(new Paginator(1, 1, ChangelogService::PAGE_SIZE));

        $this->assertSame(
            [['Child Game', 'EU']],
            array_map(
                static fn (ChangelogEntry $entry): array => [$entry->getParam1Name(), $entry->getParam1Region()],
                $entries
            )
        );
    }

    public function testRescansAndNewVersionsAreNeitherListedNorCounted(): void
    {
        $this->addChange('2024-01-03', 'GAME_MERGE');
        $this->addChange('2024-01-02', 'GAME_VERSION');
        $this->addChange('2024-01-01', 'GAME_UPDATE');
        $this->addChange('2023-12-31 12:00:00', 'GAME_RESCAN');
        $this->addChange('2023-12-31', 'GAME_RESET');

        $this->assertSame(3, $this->service->getTotalChangeCount());
        $this->assertSame(['GAME_MERGE'], $this->listTypes(1, 1));
        $this->assertSame(['GAME_UPDATE'], $this->listTypes(2, 1));
        $this->assertSame(['GAME_RESET'], $this->listTypes(3, 1));
    }

    public function testChangesOfTheSameSecondKeepTheirOrderOnEveryPage(): void
    {
        $this->addChange('2024-01-02', 'GAME_CLONE');
        $this->addChange('2024-01-02', 'GAME_MERGE');
        $this->addChange('2024-01-03', 'GAME_RESET');
        $this->addChange('2024-01-02', 'GAME_UPDATE');

        $this->assertSame(['GAME_RESET', 'GAME_UPDATE'], $this->listTypes(1, 2));
        $this->assertSame(['GAME_MERGE', 'GAME_CLONE'], $this->listTypes(2, 2));
    }

    public function testEveryTypeOfTheTableIsListedOrLeftOutOnPurpose(): void
    {
        $columnType = (string) $this->fixture->fetchValue(
            "SELECT column_type FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'psn100_change' AND column_name = 'change_type'"
        );
        preg_match_all("/'([A-Z_]+)'/", $columnType, $matches);
        $storedTypes = $matches[1];

        // The table can't hold UNKNOWN. A type that the code doesn't know would be missing from the changelog.
        $knownTypes = array_map(static fn (ChangelogEntryType $type): string => $type->value, ChangelogEntryType::cases());
        $knownTypes = array_values(array_diff($knownTypes, [ChangelogEntryType::UNKNOWN->value]));
        sort($storedTypes);
        sort($knownTypes);
        $this->assertSame($knownTypes, $storedTypes);

        foreach ($storedTypes as $type) {
            $this->addChange('2026-01-01', $type);
        }

        $listedTypes = [...$this->listTypes(1, 5), ...$this->listTypes(2, 5), ...$this->listTypes(3, 5)];

        $this->assertSame(
            array_reverse(array_values(array_diff($storedTypes, ['GAME_RESCAN', 'GAME_VERSION']))),
            $listedTypes
        );
        $this->assertSame(count($listedTypes), $this->service->getTotalChangeCount());
    }

    private function addChange(string $time, string $type, int $gameId = 1, ?int $otherGameId = null): void
    {
        $this->fixture->insert(
            'psn100_change',
            ['time' => $time, 'change_type' => $type, 'param_1' => $gameId, 'param_2' => $otherGameId]
        );
    }

    /**
     * @return list<string>
     */
    private function listTypes(int $page, int $limit): array
    {
        $paginator = new Paginator($page, $this->service->getTotalChangeCount(), $limit);

        return array_map(
            static fn (ChangelogEntry $entry): string => $entry->getChangeTypeValue(),
            $this->service->getChanges($paginator)
        );
    }
}
