<?php

declare(strict_types=1);

use PSN100\PlayStationClientFactory;

require_once __DIR__ . '/TestCase.php';

final class PlayStationClientFactoryTest extends TestCase
{
    public function testGuzzleOptionsSetConnectAndRequestTimeouts(): void
    {
        $options = PlayStationClientFactory::guzzleOptions();

        $this->assertSame(15, $options['connect_timeout']);
        $this->assertSame(120, $options['timeout']);
    }

    public function testDefaultClientFactoriesUseTheTimeoutFactory(): void
    {
        $files = [
            'Admin/PlayStationWorkerAuthenticator.php',
            'Admin/PsnPlayerLookupService.php',
            'Admin/PsnTrophyTitleComparisonService.php',
        ];

        foreach ($files as $file) {
            $source = file_get_contents(__DIR__ . '/../wwwroot/classes/' . $file);

            $this->assertTrue(is_string($source));
            $this->assertStringContainsString('PlayStationClientFactory::create()', $source);
            $this->assertFalse(str_contains($source, 'new Client()'));
        }
    }

    public function testNoClassCreatesAPlayStationClientWithoutTimeouts(): void
    {
        $directory = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__ . '/../wwwroot/classes', FilesystemIterator::SKIP_DOTS)
        );

        $offenders = [];
        foreach ($directory as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (str_contains($source, 'Tustin\PlayStation\Client') && str_contains($source, 'new Client(')) {
                $offenders[] = $file->getFilename();
            }
        }

        $this->assertSame(['PlayStationClientFactory.php'], $offenders);
    }
}
