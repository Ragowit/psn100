<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';
require_once __DIR__ . '/PageProcess.php';

/**
 * Opens /stream/ as OBS does.
 */
final class StreamOverlayTest extends MysqlTestCase
{
    private const string ACCOUNT_ID = '1000000000000000001';
    private const string ONLINE_ID = 'p000000000000001';

    private MysqlTrophyFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->fixture = new MysqlTrophyFixture($this->database);
        $this->fixture->addPlayer(self::ACCOUNT_ID);
        $this->fixture->execute('UPDATE player SET bronze = 4321');
        $this->fixture->addTitle('NPWR00001_00', ['default' => ['bronze', 'gold']]);
        $this->fixture->execute("UPDATE trophy_title SET name = 'Overlay Game', bronze = 1, gold = 1");
        $this->fixture->execute(
            "INSERT INTO trophy_title_player
                (np_communication_id, account_id, bronze, silver, gold, platinum, progress, last_updated_date)
            VALUES ('NPWR00001_00', ?, 1, 0, 0, 0, 14, '2026-12-30 10:00:00')",
            [self::ACCOUNT_ID]
        );
    }

    public function testShowsProgressAndQueuesThePlayer(): void
    {
        $html = PageProcess::open('stream/index.php', ['progress' => self::ONLINE_ID, 'game' => '', 'stats' => '']);

        $this->assertStringContainsString('Overlay Game', $html);
        $this->assertStringContainsString('1/2', $html);
        $this->assertStringContainsString('14%', $html);
        $this->assertStringContainsString('4321', $html);
        $this->assertStringContainsString('<meta http-equiv="refresh" content="60">', $html);
        $this->assertSame(self::ONLINE_ID, $this->fixture->fetchValue('SELECT online_id FROM player_queue'));
    }

    public function testNorefreshLeavesOutTheRefresh(): void
    {
        $html = PageProcess::open('stream/index.php', ['player' => self::ONLINE_ID, 'norefresh' => '']);

        $this->assertStringContainsString('4321', $html);
        $this->assertFalse(str_contains($html, 'http-equiv="refresh"'));
    }

    public function testHidesWhatAPrivateProfileHides(): void
    {
        // Private players, and cheaters who are private and keep the cheater status.
        foreach (['status = 3', "status = 1, private_since = '2026-12-01 00:00:00'"] as $private) {
            $this->fixture->execute("UPDATE player SET {$private}");

            foreach (['progress', 'player'] as $overlay) {
                $html = PageProcess::open('stream/index.php', [$overlay => self::ONLINE_ID, 'game' => '', 'stats' => '']);

                $this->assertStringContainsString('</html>', $html);
                $this->assertFalse(str_contains($html, 'Overlay Game'));
                $this->assertFalse(str_contains($html, '4321'));
            }
        }
    }
}
