<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/MysqlTrophyFixture.php';

/**
 * Opens /stream/ in a PHP process of its own, as OBS does.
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
        $html = $this->render(['progress' => self::ONLINE_ID, 'game' => '', 'stats' => '']);

        $this->assertStringContainsString('Overlay Game', $html);
        $this->assertStringContainsString('1/2', $html);
        $this->assertStringContainsString('14%', $html);
        $this->assertStringContainsString('4321', $html);
        $this->assertStringContainsString('<meta http-equiv="refresh" content="60">', $html);
        $this->assertSame(self::ONLINE_ID, $this->fixture->fetchValue('SELECT online_id FROM player_queue'));
    }

    public function testNorefreshLeavesOutTheRefresh(): void
    {
        $html = $this->render(['player' => self::ONLINE_ID, 'norefresh' => '']);

        $this->assertStringContainsString('4321', $html);
        $this->assertFalse(str_contains($html, 'http-equiv="refresh"'));
    }

    public function testHidesWhatAPrivateProfileHides(): void
    {
        // Private players, and cheaters who are private and keep the cheater status.
        foreach (['status = 3', "status = 1, private_since = '2026-12-01 00:00:00'"] as $private) {
            $this->fixture->execute("UPDATE player SET {$private}");

            foreach (['progress', 'player'] as $overlay) {
                $html = $this->render([$overlay => self::ONLINE_ID, 'game' => '', 'stats' => '']);

                $this->assertStringContainsString('</html>', $html);
                $this->assertFalse(str_contains($html, 'Overlay Game'));
                $this->assertFalse(str_contains($html, '4321'));
            }
        }
    }

    /**
     * @param array<string, string> $parameters
     */
    private function render(array $parameters): string
    {
        $code = sprintf(
            '$_GET = %s; $_SERVER["REMOTE_ADDR"] = "192.0.2.1"; require %s;',
            var_export($parameters, true),
            var_export(dirname(__DIR__) . '/wwwroot/stream/index.php', true)
        );
        $environment = getenv();
        $environment['DB_HOST'] ??= '127.0.0.1';
        $environment['DB_USER'] ??= 'psn100';
        $environment['DB_PASSWORD'] ??= 'psn100';
        $environment['DB_NAME'] = (string) $this->fixture->fetchValue('SELECT DATABASE()');

        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            null,
            $environment
        );
        $this->assertTrue(is_resource($process));
        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame(0, proc_close($process));

        return $output;
    }
}
