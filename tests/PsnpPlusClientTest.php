<?php

declare(strict_types=1);

use PSN100\PsnpPlusClient;

require_once __DIR__ . '/TestCase.php';

final class PsnpPlusClientTest extends TestCase
{
    private string $temporaryDirectory;

    protected function setUp(): void
    {
        PsnpPlusClient::clearCachedList();

        $this->temporaryDirectory = sys_get_temp_dir() . '/psnp-plus-client-' . uniqid('', true);
        if (!is_dir($this->temporaryDirectory)) {
            mkdir($this->temporaryDirectory, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->temporaryDirectory)) {
            return;
        }

        $files = glob($this->temporaryDirectory . '/*');
        if ($files !== false) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }

        rmdir($this->temporaryDirectory);
    }

    public function testFetchListPrefersCachedFile(): void
    {
        $cacheFile = $this->temporaryDirectory . '/cache.json';
        file_put_contents($cacheFile, json_encode(['list' => [123 => ['trophies' => [1, 2, 3]]]], JSON_THROW_ON_ERROR));

        $client = new class ($cacheFile) extends PsnpPlusClient {
            public int $downloadCalls = 0;

            protected function downloadListJson(): string
            {
                $this->downloadCalls++;

                return json_encode(['list' => [456 => ['trophies' => [9]]]], JSON_THROW_ON_ERROR);
            }
        };

        $result = $client->getTrophiesByPsnprofilesId();

        $this->assertSame([123 => [1, 2, 3]], $result);
        $this->assertSame(0, $client->downloadCalls);
    }

    public function testDownloadToPathWritesNormalizedCache(): void
    {
        $cacheFile = $this->temporaryDirectory . '/cache.json';

        $client = new class ($cacheFile) extends PsnpPlusClient {
            protected function downloadListJson(): string
            {
                return json_encode(['list' => ['789' => ['trophies' => [5], 'note' => 'Test']]], JSON_THROW_ON_ERROR);
            }
        };

        $client->downloadToPath($cacheFile);

        $contents = file_get_contents($cacheFile);
        $this->assertTrue($contents !== false, 'Cache file should be readable.');

        $decoded = json_decode($contents === false ? '' : $contents, true);
        $this->assertSame(['list' => [789 => ['trophies' => [5], 'note' => 'Test']]], $decoded);

        $this->assertSame([789 => [5]], $client->getTrophiesByPsnprofilesId());
    }

    public function testDownloadToPathReportsWhyTheCacheCouldNotBeReplaced(): void
    {
        // Renaming a file onto an existing directory fails with a PHP warning.
        $cachePath = $this->temporaryDirectory . '/cache.json';
        mkdir($cachePath);

        $client = new class ($cachePath) extends PsnpPlusClient {
            protected function downloadListJson(): string
            {
                return json_encode(['list' => []], JSON_THROW_ON_ERROR);
            }
        };

        try {
            $client->downloadToPath($cachePath);
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Unable to write PSNP+ cache file: rename(', $exception->getMessage());
            $this->assertTrue($exception->getPrevious() instanceof ErrorException);
        } finally {
            rmdir($cachePath);
        }

        $leftovers = glob($this->temporaryDirectory . '/psnp-plus-cache-*');
        $this->assertSame([], $leftovers === false ? [] : $leftovers, 'Temporary file should be removed.');
    }

    public function testCacheOnlyClientDoesNotDownloadWhenCacheIsMissing(): void
    {
        $client = new class ($this->temporaryDirectory . '/missing.json', false) extends PsnpPlusClient {
            public int $downloadCalls = 0;

            protected function downloadListJson(): string
            {
                $this->downloadCalls++;

                return json_encode(['list' => [123 => ['note' => 'Live note']]], JSON_THROW_ON_ERROR);
            }
        };

        $this->assertSame(null, $client->getNote(123));
        $this->assertSame([], $client->getTrophiesByPsnprofilesId());
        $this->assertSame(0, $client->downloadCalls);
    }

    public function testCacheOnlyClientDoesNotDownloadWhenCacheIsCorrupt(): void
    {
        $cacheFile = $this->temporaryDirectory . '/cache.json';
        file_put_contents($cacheFile, '{not json');

        $client = new class ($cacheFile, false) extends PsnpPlusClient {
            public int $downloadCalls = 0;

            protected function downloadListJson(): string
            {
                $this->downloadCalls++;

                return json_encode(['list' => []], JSON_THROW_ON_ERROR);
            }
        };

        $this->assertSame(null, $client->getNote(123));
        $this->assertSame(0, $client->downloadCalls);
    }

    public function testCacheOnlyClientReadsNoteFromCache(): void
    {
        $cacheFile = $this->temporaryDirectory . '/cache.json';
        $cacheContents = json_encode(['list' => [123 => ['note' => ' Cached note ']]], JSON_THROW_ON_ERROR);
        file_put_contents($cacheFile, $cacheContents);

        $client = new PsnpPlusClient($cacheFile, false);

        $this->assertSame('Cached note', $client->getNote(123));
    }

    public function testDefaultClientDownloadsWhenCacheIsMissing(): void
    {
        $client = new class ($this->temporaryDirectory . '/missing.json') extends PsnpPlusClient {
            public int $downloadCalls = 0;

            protected function downloadListJson(): string
            {
                $this->downloadCalls++;

                return json_encode(['list' => [123 => ['note' => 'Live note']]], JSON_THROW_ON_ERROR);
            }
        };

        $this->assertSame('Live note', $client->getNote(123));
        $this->assertSame(1, $client->downloadCalls);
    }
}
