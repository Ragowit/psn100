<?php

declare(strict_types=1);

require_once __DIR__ . '/MergeTestCase.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * The admin pages for merged games: the list of those whose versions differ, and the forms that it links to.
 */
final class AdminMergePagesTest extends MergeTestCase
{
    private const string LIST = 'admin/merge-differences.php';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
    }

    public function testLinksToTheNextStepOfEveryVersion(): void
    {
        $this->addMergedGame(['First Win'], ['First Win', 'Night Rider'], ['First Win']);
        [$game, $ps4, $ps5] = array_map($this->gameId(...), [self::MERGED, self::PS4, self::PS5]);

        $html = PageProcess::open(self::LIST, [], true);
        $this->assertStringContainsString('New trophies (1)', $html);
        $this->assertStringContainsString('Missing trophies (0)', $html);
        $this->assertSame([$this->step("rescan.php?game={$ps5}", 'Rescan')], $this->findSteps($html));

        $this->change('trophy_title', ['verified_at' => '2026-12-31 10:00:00'], ['np_communication_id' => self::PS5]);
        $this->assertSame(
            [$this->step("split.php?version={$ps5}&amp;obsolete=version", 'Split')],
            $this->findSteps(PageProcess::open(self::LIST, [], true))
        );

        $this->addTrophy(self::PS5, 'Night Rider');
        $this->assertSame(
            [
                $this->step("copy.php?child={$ps4}&amp;parent={$game}", 'Copy'),
                $this->step("copy.php?child={$ps5}&amp;parent={$game}", 'Copy'),
            ],
            $this->findSteps(PageProcess::open(self::LIST, [], true))
        );

        $this->addTrophy(self::MERGED, 'Night Rider');
        $this->assertSame(
            [
                $this->step("merge.php?parent={$game}&amp;child={$ps4}&amp;method=order#merge", 'Merge again'),
                $this->step("merge.php?parent={$game}&amp;child={$ps5}&amp;method=order#merge", 'Merge again'),
            ],
            $this->findSteps(PageProcess::open(self::LIST, [], true))
        );

        $this->change('trophy', ['name' => 'Sunrise', 'detail' => ''], ['np_communication_id' => self::MERGED, 'order_id' => 1]);
        $this->assertSame(
            [
                $this->step("merge.php?parent={$game}&amp;child={$ps4}#merge", 'Compare'),
                $this->step("merge.php?parent={$game}&amp;child={$ps5}#merge", 'Compare'),
            ],
            $this->findSteps(PageProcess::open(self::LIST, [], true))
        );
    }

    public function testShowsTheGamesWithMissingTrophiesInAListOfTheirOwn(): void
    {
        $this->addMergedGame(['First Win', 'Forgotten'], ['First Win'], ['First Win']);

        foreach ([[], ['show' => 'everything'], ['show' => ['missing']]] as $query) {
            $this->assertStringContainsString('There are no such games.', PageProcess::open(self::LIST, $query, true));
        }

        $html = PageProcess::open(self::LIST, ['show' => 'missing'], true);
        $this->assertStringContainsString('New trophies (0)', $html);
        $this->assertStringContainsString('Missing trophies (1)', $html);
        $this->assertStringContainsString('Forgotten', $html);
        $this->assertSame(
            [$this->step('split.php?game=' . $this->gameId(self::MERGED) . '#delete', 'Clone again')],
            $this->findSteps($html)
        );
    }

    public function testShowsWhatIsMergedIntoTheWrongTrophy(): void
    {
        $this->addMergedGame(['First Win', 'Night Rider'], ['First Win', 'Nachtfahrer'], ['First Win', 'Night Rider']);
        [$game, $ps4] = array_map($this->gameId(...), [self::MERGED, self::PS4]);
        $this->change('trophy_title', ['verified_at' => '2026-12-31 10:00:00'], ['np_communication_id' => self::PS4]);
        $this->change('trophy', ['detail' => ''], ['np_communication_id' => self::PS4]);
        $this->change('trophy_merge', ['parent_order_id' => 0], ['child_np_communication_id' => self::PS4]);

        $html = PageProcess::open(self::LIST, ['show' => 'missing'], true);
        $this->assertStringContainsString('<summary>2 merged into one</summary>', $html);
        $this->assertStringContainsString(
            'Nachtfahrer (trophy ' . $this->fixture->trophyId(self::PS4, 1) . ')',
            $html
        );
        $this->assertSame(
            [$this->step("merge.php?parent={$game}&amp;child={$ps4}#merge", 'Compare')],
            $this->findSteps($html)
        );
    }

    public function testShowsWhatTheMergedGameHasTwice(): void
    {
        $this->addMergedGame(['First Win', 'Night Rider', 'Night Rider'], ['First Win', 'Night Rider'], [
            'First Win',
            'Night Rider',
        ]);
        $this->change('trophy_merge', ['parent_order_id' => 2], [
            'child_np_communication_id' => self::PS5,
            'child_order_id' => 1,
        ]);

        $html = PageProcess::open(self::LIST, ['show' => 'missing'], true);
        $this->assertStringContainsString('<summary>1 twice</summary>', $html);
        $this->assertSame(
            [$this->step('split.php?game=' . $this->gameId(self::MERGED) . '#delete', 'Clone again')],
            $this->findSteps($html)
        );
    }

    public function testDividesALongListIntoPages(): void
    {
        foreach (range(1, 26) as $number) {
            $game = sprintf('MERGE_%06d', $number);
            $version = sprintf('NPWR%05d_00', $number);
            $this->fixture->addTitle($game, ['default' => ['bronze', 'silver']]);
            $this->fixture->addTitle($version, ['default' => ['bronze']]);
            $this->fixture->addMerge($version, $game);
        }

        $html = PageProcess::open(self::LIST, ['show' => 'missing'], true);
        $this->assertStringContainsString('MERGE_000026', $html);
        $this->assertFalse(str_contains($html, 'MERGE_000001'));
        $this->assertStringContainsString('show=missing&amp;page=2', $html);

        $html = PageProcess::open(self::LIST, ['show' => 'missing', 'page' => '2'], true);
        $this->assertStringContainsString('MERGE_000001', $html);
        $this->assertFalse(str_contains($html, 'MERGE_000002'));
    }

    public function testEscapesTheNames(): void
    {
        $this->addMergedGame(['First Win'], ['First Win', '<b>Trophy</b>'], ['First Win']);
        $this->change('trophy_title', ['name' => '<b>Game</b>'], ['np_communication_id' => self::MERGED]);
        $this->change('trophy_title', ['name' => '<b>Version</b>'], ['np_communication_id' => self::PS4]);
        $this->change('trophy_group', ['name' => '<b>Group</b>'], ['np_communication_id' => self::PS4]);

        $html = PageProcess::open(self::LIST, [], true);

        foreach (['Game', 'Version', 'Group', 'Trophy'] as $name) {
            $this->assertStringContainsString("&lt;b&gt;{$name}&lt;/b&gt;", $html);
        }

        $this->assertFalse(str_contains($html, '<b>'));
    }

    public function testShowsNothingToAVisitor(): void
    {
        $this->assertSame('', PageProcess::open(self::LIST, []));
    }

    public function testFillsInTheFormsFromTheLinks(): void
    {
        $this->assertSame(
            ['child' => '7', 'parent' => '9'],
            $this->findValues(PageProcess::open('admin/copy.php', ['child' => '7', 'parent' => '9'], true))
        );
        $this->assertSame(['game' => '7'], $this->findValues(
            PageProcess::open('admin/rescan.php', ['game' => '7'], true)
        ));

        $html = PageProcess::open('admin/merge.php', ['parent' => '9', 'child' => '7', 'method' => 'icon'], true);
        $this->assertSame(['parent' => '9', 'child' => '7'], $this->findValues($html));
        $this->assertSame(['icon'], $this->findSelected($html));

        $html = PageProcess::open('admin/split.php', ['version' => '7', 'obsolete' => 'others'], true);
        $this->assertSame(['version' => '7', 'game' => ''], $this->findValues($html));
        $this->assertSame(['others'], $this->findSelected($html));

        // Only the form for deleting a game can be filled in with one.
        $html = PageProcess::open('admin/split.php', ['game' => '9'], true);
        $this->assertSame(['version' => '', 'game' => '9'], $this->findValues($html));
        $this->assertSame([], $this->findSelected($html));
    }

    public function testLeavesTheFormsEmptyWhenTheLinkIsWrong(): void
    {
        $query = [
            'parent' => '"><b>',
            'child' => ['7'],
            'game' => '-1',
            'version' => '"><b>',
            'method' => '"><b>',
            'obsolete' => ['others'],
        ];
        $expected = [
            'copy' => ['child', 'parent'],
            'merge' => ['parent', 'child'],
            'rescan' => ['game'],
            'split' => ['version', 'game'],
        ];

        foreach ($expected as $page => $fields) {
            $html = PageProcess::open("admin/{$page}.php", $query, true);
            $this->assertSame(array_fill_keys($fields, ''), $this->findValues($html));
            $this->assertFalse(str_contains($html, '"><b>'));
            $this->assertFalse(str_contains($html, ' selected'));
        }
    }

    /**
     * @param list<string> $game the names of its trophies
     * @param list<string> $ps4
     * @param list<string> $ps5
     */
    private function addMergedGame(array $game, array $ps4, array $ps5): void
    {
        foreach ([self::MERGED => $game, self::PS4 => $ps4, self::PS5 => $ps5] as $npCommunicationId => $names) {
            $this->addGame($npCommunicationId, ['default' => $names]);
        }

        $this->fixture->addMerge(self::PS4, self::MERGED);
        $this->fixture->addMerge(self::PS5, self::MERGED);
    }

    private function addTrophy(string $npCommunicationId, string $name): void
    {
        $this->fixture->addTrophy($npCommunicationId, 'default', 1, 'bronze');
        $this->change('trophy', ['name' => $name], ['np_communication_id' => $npCommunicationId, 'order_id' => 1]);
    }

    private function step(string $url, string $label): string
    {
        return "<a href=\"/admin/{$url}\">{$label}</a>";
    }

    /**
     * @return list<string> the links to the forms
     */
    private function findSteps(string $html): array
    {
        preg_match_all('~<a href="/admin/(?:copy|merge|rescan|split)\.php[^>]*>[^<]*</a>~', $html, $links);

        return $links[0];
    }

    /**
     * @return array<string, string> the values of the number fields that can be filled in, by name
     */
    private function findValues(string $html): array
    {
        preg_match_all('/<input type="number"[^>]* name="(\w+)"[^>]* value="([^"]*)">/', $html, $fields);

        return array_combine($fields[1], $fields[2]);
    }

    /**
     * @return list<string> the chosen options
     */
    private function findSelected(string $html): array
    {
        preg_match_all('/<option value="(\w*)" selected>/', $html, $options);

        return $options[1];
    }
}
