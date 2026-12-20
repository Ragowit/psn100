<?php

declare(strict_types=1);

use PSN100\Cron\CodeChangeWatcher;

require_once __DIR__ . '/TestCase.php';

final class CodeChangeWatcherTest extends TestCase
{
    private string $directory = '';

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/psn100-code-watch-' . bin2hex(random_bytes(6));
        mkdir($this->directory . '/Cron', 0700, true);
        $this->writeFile('Cron/Worker.php', 1_000);
        $this->writeFile('Other.php', 900);
    }

    protected function tearDown(): void
    {
        foreach (['Cron/Worker.php', 'Cron/New.php', 'Other.php', 'notes.txt'] as $file) {
            if (is_file($this->directory . '/' . $file)) {
                unlink($this->directory . '/' . $file);
            }
        }
        @rmdir($this->directory . '/Cron');
        @rmdir($this->directory);
    }

    public function testUnchangedCodeIsNotReported(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher([$this->directory], 60, 30, function () use (&$now): int {
            return $now;
        });

        $now += 600;
        $this->assertFalse($watcher->hasChanged());
    }

    public function testChangedFileIsReportedOnceTheUploadHasSettled(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher([$this->directory], 60, 30, function () use (&$now): int {
            return $now;
        });

        $this->writeFile('Cron/Worker.php', 2_050);
        $now = 2_050;
        $this->assertFalse($watcher->hasChanged(), 'checked within the interval');

        $now = 2_060;
        $this->assertFalse($watcher->hasChanged(), 'change first seen');

        $this->writeFile('Other.php', 2_100, '<?php // still uploading');
        $now = 2_120;
        $this->assertFalse($watcher->hasChanged(), 'code changed again, settle time restarts');

        $now = 2_180;
        $this->assertTrue($watcher->hasChanged());
    }

    public function testUploadKeepingAnOlderTimestampIsNoticed(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher([$this->directory], 0, 0, function () use (&$now): int {
            return $now;
        });

        $this->writeFile('Cron/Worker.php', 500, '<?php // uploaded with its original timestamp');
        $this->assertTrue($watcher->hasChanged());
    }

    public function testRevertedChangeIsNotReported(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher([$this->directory], 0, 30, function () use (&$now): int {
            return $now;
        });

        $this->writeFile('Cron/Worker.php', 1_500);
        $this->assertFalse($watcher->hasChanged());

        $this->writeFile('Cron/Worker.php', 1_000);
        $now = 2_100;
        $this->assertFalse($watcher->hasChanged());
    }

    public function testNewFileInSubdirectoryCounts(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher([$this->directory], 0, 0, function () use (&$now): int {
            return $now;
        });

        $this->writeFile('Cron/New.php', 500);
        $this->assertTrue($watcher->hasChanged());
    }

    public function testNonPhpFilesAndMissingDirectoriesAreIgnored(): void
    {
        $now = 2_000;
        $watcher = new CodeChangeWatcher(
            [$this->directory, $this->directory . '/missing'],
            0,
            0,
            function () use (&$now): int {
                return $now;
            }
        );

        $this->writeFile('notes.txt', 1_900);
        $this->assertFalse($watcher->hasChanged());
    }

    public function testSingleWatchedFileCountsWhateverItsExtension(): void
    {
        $this->writeFile('notes.txt', 1_000, 'v1');
        $now = 2_000;
        $watcher = new CodeChangeWatcher(
            [$this->directory . '/Cron', $this->directory . '/notes.txt', $this->directory . '/missing.php'],
            60,
            30,
            function () use (&$now): int {
                return $now;
            }
        );

        $this->writeFile('Other.php', 1_500, '<?php // outside the watched paths');
        $now = 2_100;
        $this->assertFalse($watcher->hasChanged(), 'Other.php is not watched');

        $this->writeFile('notes.txt', 1_000, 'version 2');
        $now = 2_200;
        $this->assertFalse($watcher->hasChanged(), 'change first seen');
        $now = 2_300;
        $this->assertTrue($watcher->hasChanged());
    }

    public function testEmptyDirectoryListIsRejected(): void
    {
        try {
            new CodeChangeWatcher([]);
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('At least one directory must be watched.', $exception->getMessage());
        }
    }

    public function testApplicationWatcherStartsUnchanged(): void
    {
        $this->assertFalse(CodeChangeWatcher::forApplicationCode()->hasChanged());
    }

    public function testScanWorkerChecksForChangedCodeBetweenPlayersAndKeepsItsLoop(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../wwwroot/classes/Cron/ThirtyMinuteCronJob.php');
        $loop = strpos($source, 'while (true) {');
        $check = strpos($source, '$this->codeChangeWatcher->hasChanged()');
        $login = strpos($source, '$this->workerLoginSession->authenticate($this->workerId)');

        $this->assertTrue($loop !== false && $check !== false && $login !== false);
        $this->assertTrue($loop < $check && $check < $login);
    }

    private function writeFile(string $name, int $modified, string $contents = '<?php'): void
    {
        $path = $this->directory . '/' . $name;
        file_put_contents($path, $contents);
        touch($path, $modified);
    }
}
