<?php

declare(strict_types=1);

use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;
use PSN100\PlayerStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * The scan log on the About page, and scan_log_poll.php that keeps it up to date.
 */
final class ScanLogTest extends MysqlTestCase
{
    private const string HIDDEN = '<span style="color: #9d9d9d; font-weight: bold;">(H)</span>';

    public function testTellsHowManyPlayersWereScannedAndHowManyAreNew(): void
    {
        $this->database->exec(
            <<<'SQL'
            INSERT INTO player (account_id, online_id, country, plus, about_me, status, last_updated_date)
            WITH RECURSIVE numbers (number) AS (
                SELECT 1 UNION ALL SELECT number + 1 FROM numbers WHERE number < 1000
            )
            SELECT number, CONCAT('New', number), 'se', 0, '', 0, NOW() - INTERVAL 23 HOUR FROM numbers
            SQL
        );
        $this->addPlayer(1001, 'NewYesterday', hoursAgo: 25);
        $this->addPlayer(1002, 'Ranked', ['rank_last_week' => 5]);
        $this->addPlayer(1003, 'Cheater', ['status' => PlayerStatus::FLAGGED->value]);

        $this->assertSame(
            '1,002 players were scanned in the last 24 hours, and 1,001 new players added to the leaderboards this'
                . ' week!',
            self::readText(self::openScanLog()->querySelector('p'))
        );
    }

    public function testListsTheTenLatestScans(): void
    {
        foreach (range(1, 9) as $hour) {
            $this->addPlayer($hour, "Hour{$hour}", hoursAgo: $hour);
        }
        $this->addPlayer(10, 'First', hoursAgo: 0);
        $this->addPlayer(11, 'AlsoHour9', hoursAgo: 9);
        $this->fixture->addPlayer('12', ['online_id' => 'Waiting', 'status' => PlayerStatus::NEW_PLAYER->value]);

        $this->assertSame(
            ['First', 'Hour1', 'Hour2', 'Hour3', 'Hour4', 'Hour5', 'Hour6', 'Hour7', 'Hour8', 'AlsoHour9'],
            array_keys(self::readRows(self::openScanLog()))
        );
    }

    public function testARowTellsAboutThePlayer(): void
    {
        $hidden = ['trophy_count_npwr' => 9, 'trophy_count_sony' => 10];
        $grey = static fn (string $status): string => "N/A <br> <span style=\"color: #9d9d9d;\">({$status})</span>";
        $players = [
            'Climber' => [8, ['rank_last_week' => 10] + $hidden, '8 ' . self::HIDDEN
                . ' <br> <span style="color: #0bd413;">(+2)</span>'],
            'Steady' => [9, ['rank_last_week' => 9], '9 <br> <span style="color: #0070d1;">(=)</span>'],
            'Newcomer' => [1234, [], '1234 <br> <span>(New!)</span>'],
            // Waits for the ranks to be calculated.
            'Scanned' => [null, $hidden, 'N/A <br> <span>(New!)</span>'],
            'Returned' => [null, ['rank_last_week' => 7], 'N/A <br>'],
            // The ranks are from before the player got the status.
            'Cheater' => [3, ['rank_last_week' => 3, 'status' => 1] + $hidden, $grey('Cheater')],
            'Secret' => [4, ['status' => 3], $grey('Private')],
            'Away' => [null, ['rank_last_week' => 5, 'status' => 4], $grey('Inactive')],
            'Gone' => [6, ['rank_last_week' => 6, 'status' => 5], 'N/A <br>'],
        ];

        foreach (array_keys($players) as $index => $name) {
            [$rank, $columns] = $players[$name];
            $this->addPlayer($index + 1, $name, $columns + ['level' => 401, 'progress' => 55], $index);

            if ($rank !== null) {
                $this->fixture->insert('player_ranking', ['account_id' => $index + 1, 'ranking' => $rank]);
            }
        }

        $rows = self::readRows(self::openScanLog());
        $this->assertSame(array_keys($players), array_keys($rows));

        foreach ($players as $name => [, , $rank]) {
            $level = in_array($name, ['Cheater', 'Secret'], true) ? 'N/A' : '401';

            $this->assertSame([$name, $rank, $level], [$name, $rows[$name][0], $rows[$name][1]]);
        }
    }

    public function testARowLeadsToThePlayer(): void
    {
        $this->fixture->addPlayer('1', [
            'online_id' => '<b>A&B</b>',
            'avatar_url' => 'a1.png',
            'country' => 'gb',
            'last_updated_date' => '2026-12-31 23:59:58',
        ]);
        $row = self::openScanLog()->querySelector('tr[data-scan]');
        $date = $row?->querySelector('.js-localized-date');
        $links = iterator_to_array($row?->querySelectorAll('a') ?? []);
        $pictures = iterator_to_array($row?->querySelectorAll('.hstack img') ?? []);

        $this->assertSame('<b>A&B</b> 2026-12-31 23:59:58', $row?->getAttribute('data-scan'));
        $this->assertSame(['2026-12-31 23:59:58', 'medium'], [
            $date?->getAttribute('data-timestamp'),
            $date?->getAttribute('data-time-style'),
        ]);
        $this->assertSame(['', '<b>A&B</b>'], array_map(self::readText(...), $links));
        $this->assertSame(
            array_fill(0, 2, '/player/%3Cb%3EA%26B%3C%2Fb%3E'),
            array_map(static fn (Dom\Element $link): ?string => $link->getAttribute('href'), $links)
        );
        $this->assertSame(
            [['/thumbnail/avatar/a1.png', ''], ['/img/country/gb.svg', 'United Kingdom']],
            array_map(
                static fn (Dom\Element $picture): array => [$picture->getAttribute('src'), $picture->getAttribute('alt')],
                $pictures
            )
        );
    }

    public function testThePageIsKeptUpToDateWithTheSameScanLog(): void
    {
        $this->addPlayer(1, 'Hunter');
        $page = PageProcess::visit('/about');
        [$statusCode, $html] = self::poll();

        $this->assertStringContainsString('<script src="/js/scan-log.js', $page);
        $this->assertSame(200, $statusCode);
        $this->assertCount(1, self::readRows(self::findScanLog($html)));
        $this->assertSame(self::findScanLog($page)->innerHTML, self::findScanLog($html)->innerHTML);
    }

    public function testNobodyGetsItTooOften(): void
    {
        [$limit] = IpRateLimitBucket::ScanLogPoll->limits();
        $service = new IpRateLimitService($this->database);

        for ($request = 1; $request < $limit; $request++) {
            (void) $service->checkAndRecord('192.0.2.1', IpRateLimitBucket::ScanLogPoll);
        }

        $this->assertSame(200, self::poll()[0]);
        $this->assertSame([429, ''], self::poll());
    }

    /**
     * @param array<string, int|string> $columns
     */
    private function addPlayer(int $accountId, string $onlineId, array $columns = [], int $hoursAgo = 1): void
    {
        $this->fixture->addPlayer((string) $accountId, $columns + [
            'online_id' => $onlineId,
            'last_updated_date' => gmdate('Y-m-d H:i:s', time() - $hoursAgo * 3600),
        ]);
    }

    /**
     * @return array{int, string} the status code and the HTML
     */
    private static function poll(): array
    {
        return PageProcess::request('/scan_log_poll.php', 'scan_log_poll.php');
    }

    private static function openScanLog(): Dom\Element
    {
        return self::findScanLog(PageProcess::visit('/about'));
    }

    private static function findScanLog(string $html): Dom\Element
    {
        return Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR)->getElementById('scan-log')
            ?? throw new RuntimeException("There is no scan log: {$html}");
    }

    /**
     * @return array<string, array{string, string}> the cells with the rank, as HTML, and the level, by player
     */
    private static function readRows(Dom\Element $scanLog): array
    {
        $rows = [];

        foreach ($scanLog->querySelectorAll('tbody tr') as $row) {
            [$rank, , $player, $level] = iterator_to_array($row->children);
            $rows[self::readText($player)] = [self::trim($rank->innerHTML), self::readText($level)];
        }

        return $rows;
    }

    private static function readText(?Dom\Element $element): string
    {
        return self::trim((string) $element?->textContent);
    }

    private static function trim(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }
}
