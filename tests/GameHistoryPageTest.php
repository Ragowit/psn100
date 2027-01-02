<?php

declare(strict_types=1);

use PSN100\TrophyHistoryRecorder;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

final class GameHistoryPageTest extends MysqlTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame('NPWR00001_00', ['id' => 42, 'name' => 'Race', 'icon_url' => 'race.png']);
    }

    public function testAGameWithoutHistorySaysSo(): void
    {
        $page = $this->openPage();

        $this->assertSame(
            ['No trophy data history has been recorded for this game yet.'],
            self::findTexts($page, '//main//div[contains(@class, "alert-info")]')
        );
        $this->assertSame([], self::findTexts($page, '//main//div[@class="card"]'));
    }

    public function testEachVersionShowsWhatIsNewAndWhatChanged(): void
    {
        $recorder = new TrophyHistoryRecorder($this->database);
        $this->addTrophy('default', 0, 'Win <10> races');
        $this->addTrophy('default', 1, 'Lose a race');
        $recorder->recordByTitleId(42);
        $this->fixture->execute("UPDATE trophy_title SET set_version = '01.10', detail = 'About boats'");
        $this->fixture->execute("UPDATE trophy SET detail = 'Win <20> races' WHERE order_id = 0");
        $this->fixture->insert(
            'trophy_group',
            ['np_communication_id' => 'NPWR00001_00', 'group_id' => '001', 'name' => 'Boats']
        );
        $this->addTrophy('001', 2, 'Sink a boat');
        $this->fixture->setUnobtainable('NPWR00001_00', 2);
        $recorder->recordByTitleId(42);
        $this->fixture->execute("UPDATE trophy_title_history SET discovered_at = '2026-02-03 04:05:06'");

        $page = $this->openPage();
        $latest = '(//main//div[@class="card"])[1]';
        $first = '(//main//div[@class="card"])[2]';
        $groups = "//h2[.='Trophy Groups']/following::table[1]/tbody/tr";
        $trophies = "//h2[.='Trophies']/following::table[1]/tbody/tr";
        $expected = [
            "//main//div[contains(@class, 'alert-info')]" => [],
            "{$latest}//span[@class='fw-semibold']" => ['Version 01.10 New'],
            "{$first}//span[@class='fw-semibold']" => ['Version 01.00 New'],
            "{$latest}//time/@datetime" => ['2026-02-03T04:05:06+00:00'],
            // The game has the same picture in the latest version, and no text in the first one.
            "{$latest}//div[contains(@class, 'row')]/div" => ['Previous value:—New value:About boats'],
            "{$latest}//div[contains(@class, 'row')]//img/@src" => [],
            "{$first}//div[contains(@class, 'row')]/div" => ['New value:'],
            "{$first}//div[contains(@class, 'row')]//img/@src" => ['/thumbnail/title/race.png'],
            "{$latest}//h2" => ['Trophy Groups', 'Trophies'],
            "{$first}//h2" => ['Trophies'],
            "{$latest}{$groups}[@class='table-success']" => ['001 Boats — —'],
            // The second trophy is the same in the latest version.
            "{$latest}{$trophies}/td[2]" => ['0', '2'],
            "{$latest}{$trophies}[@class='table-success']" => ['001 2 Trophy 2 Sink a boat — —'],
            "{$latest}{$trophies}[1]/td[@class='table-success']/div/div" => [
                'Previous value:Win <10> races',
                'New value:Win <20> races',
            ],
            "{$latest}{$trophies}//mark" => ['<10>', '<20>'],
            "{$latest}{$trophies}//span[contains(@class, 'text-bg-warning')]" => ['2'],
            "{$first}{$trophies}[@class='table-success']" => [
                'default 0 Trophy 0 Win <10> races — —',
                'default 1 Trophy 1 Lose a race — —',
            ],
        ];

        foreach ($expected as $xpath => $texts) {
            $this->assertSame([$xpath => $texts], [$xpath => self::findTexts($page, $xpath)]);
        }
    }

    private function addTrophy(string $groupId, int $orderId, string $detail): void
    {
        $this->fixture->addTrophy(
            'NPWR00001_00',
            $groupId,
            $orderId,
            'bronze',
            ['name' => "Trophy {$orderId}", 'detail' => $detail]
        );
    }

    private function openPage(): Dom\XPath
    {
        return new Dom\XPath(Dom\HTMLDocument::createFromString(
            PageProcess::visit('/game-history/42-race'),
            LIBXML_NOERROR | Dom\HTML_NO_DEFAULT_NS
        ));
    }

    /**
     * @return list<string> without needless space
     */
    private static function findTexts(Dom\XPath $page, string $xpath): array
    {
        $texts = [];

        foreach ($page->query($xpath) as $node) {
            $texts[] = trim((string) preg_replace('/\s+/u', ' ', (string) $node->textContent));
        }

        return $texts;
    }
}
