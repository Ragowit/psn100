<?php

declare(strict_types=1);

use PSN100\Changelog\Changelog;
use PSN100\Changelog\ChangelogEntry;
use PSN100\ChangelogEntryType;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

final class ChangelogTest extends MysqlTestCase
{
    private Changelog $changelog;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->changelog = new Changelog($this->database);
    }

    public function testThePageHasTheChangesOfEveryDateUnderAHeading(): void
    {
        $this->fixture->addGame('NPWR00001_00', ['id' => 1, 'name' => 'Racer World', 'platform' => 'PS4,PS5']);
        $this->fixture->addGame('NPWR00002_00', ['id' => 2, 'name' => 'Racer', 'platform' => 'PS4'], ['region' => 'EU']);
        $this->addChange('2026-12-30 23:59:59', 'GAME_UPDATE', 1);
        $this->addChange('2026-12-31 08:05:09', 'GAME_MERGE', 2, 1);
        $this->addChange('2026-12-31 12:00:00', 'GAME_DELETE', 3, null, 'Old Racer');

        $page = PageProcess::visit('/changelog');
        $list = (string) preg_replace('/\s+/', ' ', strip_tags(
            substr($page, (int) strpos($page, 'id="changelog">') + 15),
            '<h2>'
        ));

        $this->assertStringContainsString('<title>Changelog ~ PSN 100%</title>', $page);
        $this->assertStringContainsString('datetime="2026-12-31T08:05:09+00:00"', $page);
        $this->assertStringContainsString('src="/js/changelog.js?v=', $page);
        $this->assertTrue(str_starts_with(
            $list,
            ' <h2 class="col-12">2026-12-31</h2>'
                . " 12:00:00 The merged game entry for 'Old Racer' has been deleted."
                . ' 08:05:09 Racer EU (PS4) was merged into Racer World (PS4 PS5)'
                . ' <h2 class="col-12">2026-12-30</h2>'
                . ' 23:59:59 Racer World (PS4 PS5) was updated. '
        ), $list);
    }

    public function testThePageHasFiftyChanges(): void
    {
        foreach (range(1, 51) as $gameId) {
            $this->fixture->addGame(sprintf('NPWR%05d_00', $gameId), ['id' => $gameId, 'name' => "Game {$gameId}"]);
            $this->addChange('2026-12-31', 'GAME_UPDATE', $gameId);
        }

        $this->assertSame(50, substr_count(PageProcess::visit('/changelog'), 'was updated.'));
        $lastPage = PageProcess::visit('/changelog?page=2');
        $this->assertSame(1, substr_count($lastPage, 'was updated.'));
        $this->assertStringContainsString('>Game 1</a>', $lastPage);
    }

    public function testRescansAndNewVersionsAreNeitherListedNorCounted(): void
    {
        $this->addChange('2024-01-03', 'GAME_MERGE');
        $this->addChange('2024-01-02', 'GAME_VERSION');
        $this->addChange('2024-01-01', 'GAME_UPDATE');
        $this->addChange('2023-12-31 12:00:00', 'GAME_RESCAN');
        $this->addChange('2023-12-31', 'GAME_RESET');

        $this->assertSame(3, $this->changelog->paginate(1)->getTotalCount());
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

        // A type that the code doesn't know would be missing from the changelog.
        $knownTypes = array_column(ChangelogEntryType::cases(), 'value');
        sort($storedTypes);
        sort($knownTypes);
        $this->assertSame($knownTypes, $storedTypes);

        foreach ($storedTypes as $type) {
            $this->addChange('2026-01-01', $type);
        }

        $this->assertSame(
            array_reverse(array_values(array_diff($storedTypes, ['GAME_RESCAN', 'GAME_VERSION']))),
            $this->listTypes(1, 50)
        );
    }

    private function addChange(
        string $time,
        string $type,
        int $gameId = 1,
        ?int $otherGameId = null,
        ?string $extra = null,
    ): void {
        $this->fixture->insert('psn100_change', [
            'time' => $time,
            'change_type' => $type,
            'param_1' => $gameId,
            'param_2' => $otherGameId,
            'extra' => $extra,
        ]);
    }

    /**
     * @return list<string>
     */
    private function listTypes(int $page, int $pageSize): array
    {
        return array_map(
            static fn (ChangelogEntry $entry): string => $entry->type->value,
            $this->changelog->getEntries($this->changelog->paginate($page, $pageSize))
        );
    }
}
