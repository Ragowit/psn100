<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestCase.php';

/**
 * Starts the scripts in wwwroot/cron as cron does, in processes of their own.
 */
final class CronScriptTest extends MysqlTestCase
{
    private const string WEB_ROOT = __DIR__ . '/../wwwroot';

    /** A job that fails would try again for ever. */
    private const int LONGEST_RUN_SECONDS = 20;

    private const string GAME = 'NPWR00001_00';
    private const string PLAYER = '1';

    public function testTheJobsUpdateWhatTheyShould(): void
    {
        $this->fixture->addTitle(self::GAME, ['default' => ['bronze']]);
        $this->fixture->addPlayer(self::PLAYER);
        $this->fixture->earn(self::GAME, self::PLAYER, ['2026-01-01 00:00:00']);
        $this->fixture->execute(
            'INSERT INTO trophy_title_player (np_communication_id, account_id, bronze, silver, gold, platinum, progress,
                last_updated_date)
            VALUES (?, ?, 1, 0, 0, 0, 100, NOW())',
            [self::GAME, self::PLAYER]
        );

        // The others need the ranks from the first one.
        foreach (['5th_minute.php', 'hourly.php', 'daily.php', 'weekly.php'] as $script) {
            $this->assertSame([0, ''], $this->runScript($script), $script);
        }

        $this->assertSame(
            ['owners' => 1, 'rarity_percent' => '0.01', 'rank_last_week' => 1],
            $this->database->query(
                'SELECT ttm.owners, tm.rarity_percent, p.rank_last_week
                FROM trophy_title_meta ttm CROSS JOIN trophy_meta tm CROSS JOIN player p'
            )->fetch()
        );
        $log = $this->database->query('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertCount(1, $log, implode("\n", $log));
        $this->assertStringContainsString('Daily job (downloading the list of PSNP+) failed', $log[0]);
    }

    public function testAScanWorkerHasToKnowItsNumber(): void
    {
        foreach ([[], ['worker='], ['worker=0'], ['worker=-1'], ['worker=x'], ['1']] as $arguments) {
            $this->assertSame(
                [1, "Tell which worker it is: php 30th_minute.php worker=1\n"],
                $this->runScript('30th_minute.php', $arguments)
            );
        }
    }

    public function testTheSyncWithIgdbHasToHaveItsKeys(): void
    {
        [$status, $output] = $this->runScript('igdb.php', [], ['IGDB_CLIENT_ID' => 'id', 'IGDB_CLIENT_SECRET' => '']);

        $this->assertSame(255, $status);
        $this->assertStringContainsString('IGDB_CLIENT_ID and IGDB_CLIENT_SECRET must be set', $output);
    }

    public function testNoScriptCanBeRunThroughAWebServer(): void
    {
        $server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', '-t', self::WEB_ROOT],
            [1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertTrue(is_resource($server));

        try {
            // It says which port it got as soon as it is ready.
            $this->assertSame(1, preg_match('~\((http://[^)]+)\) started~', (string) fgets($pipes[2]), $matches));
            $scripts = glob(self::WEB_ROOT . '/cron/*.php');
            $this->assertTrue(is_array($scripts) && count($scripts) > 5);
            $context = stream_context_create(['http' => ['ignore_errors' => true]]);

            foreach ($scripts as $script) {
                $address = $matches[1] . '/cron/' . basename($script);
                $this->assertSame('Forbidden', file_get_contents($address, false, $context), $address);
                $this->assertStringContainsString(' 403 ', (http_get_last_response_headers() ?? [''])[0]);
            }
        } finally {
            proc_terminate($server);
            fclose($pipes[2]);
            proc_close($server);
        }
    }

    /**
     * Runs a script that can't download anything from other sites.
     *
     * @param list<string> $arguments
     * @param array<string, string> $environment
     * @return array{int, string} the exit status, and everything that the script wrote
     */
    private function runScript(string $script, array $arguments = [], array $environment = []): array
    {
        $output = tmpfile();
        $this->assertTrue(is_resource($output));
        $process = proc_open(
            [
                PHP_BINARY,
                '-d',
                'display_errors=stderr',
                '-d',
                'allow_url_fopen=0',
                self::WEB_ROOT . "/cron/{$script}",
                ...$arguments,
            ],
            [1 => $output, 2 => $output],
            $pipes,
            null,
            [...MysqlTestDatabase::processEnvironment(), ...$environment]
        );
        $this->assertTrue(is_resource($process));
        $deadline = hrtime(true) + self::LONGEST_RUN_SECONDS * 1_000_000_000;

        while (($status = proc_get_status($process))['running']) {
            if (hrtime(true) > $deadline) {
                proc_terminate($process);
                $this->fail("{$script} does not end.");
            }

            usleep(5_000);
        }

        proc_close($process);
        rewind($output);

        return [$status['exitcode'], (string) stream_get_contents($output)];
    }
}
