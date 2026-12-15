<?php

declare(strict_types=1);

use PSN100\Cron\PlayerAvatarSynchronizer;
use PSN100\ImageHashCalculator;

require_once __DIR__ . '/TestCase.php';

final class PlayerAvatarSynchronizerTest extends TestCase
{
    private PDO $database;

    private string $avatarStorageDirectory;

    private string $avatarSourcePath;

    protected function setUp(): void
    {
        $this->database = new PDO('sqlite::memory:');
        $this->database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->database->exec(
            'CREATE TABLE psn100_avatars (
                avatar_id INTEGER PRIMARY KEY AUTOINCREMENT,
                size TEXT NOT NULL,
                avatar_url TEXT NOT NULL,
                md5_hash TEXT,
                extension TEXT NOT NULL
            )'
        );

        $this->avatarStorageDirectory = sys_get_temp_dir() . '/psn100-avatar-test-' . bin2hex(random_bytes(4)) . '/';
        mkdir($this->avatarStorageDirectory, 0777, true);

        $this->avatarSourcePath = sys_get_temp_dir() . '/psn100-avatar-source-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents(
            $this->avatarSourcePath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true)
        );
    }

    public function testReturnsCachedFilenameWhenAvatarUrlAlreadyKnown(): void
    {
        $avatarUrl = 'https://example.test/avatar-xl.png';
        $query = $this->database->prepare(
            'INSERT INTO psn100_avatars(size, avatar_url, md5_hash, extension)
            VALUES(:size, :avatar_url, :md5_hash, :extension)'
        );
        $query->execute([
            ':size' => 'xl',
            ':avatar_url' => $avatarUrl,
            ':md5_hash' => 'cachedhash',
            ':extension' => 'png',
        ]);

        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => $avatarUrl,
            'l' => 'https://example.test/avatar-l.png',
            'm' => 'https://example.test/avatar-m.png',
            's' => 'https://example.test/avatar-s.png',
        ]));

        $this->assertSame('cachedhash.png', $filename);
    }

    public function testDownloadsAvatarAndPersistsCatalogRow(): void
    {
        $avatarUrl = 'file://' . $this->avatarSourcePath;
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => $avatarUrl,
            'l' => 'file:///does-not-exist.png',
            'm' => 'file:///does-not-exist.png',
            's' => 'file:///does-not-exist.png',
        ]));

        $this->assertTrue($filename !== '');
        $this->assertTrue(file_exists($this->avatarStorageDirectory . $filename));

        $query = $this->database->prepare('SELECT size, avatar_url, extension FROM psn100_avatars');
        $query->execute();
        $row = $query->fetch(PDO::FETCH_ASSOC);

        $this->assertSame('xl', $row['size']);
        $this->assertSame($avatarUrl, $row['avatar_url']);
        $this->assertSame('png', $row['extension']);
    }

    public function testFallsBackToNextAvatarSizeWhenDownloadFails(): void
    {
        $largeAvatarUrl = 'file://' . $this->avatarSourcePath;
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => 'file:///does-not-exist-xl.png',
            'l' => $largeAvatarUrl,
            'm' => 'file:///does-not-exist-m.png',
            's' => 'file:///does-not-exist-s.png',
        ]));

        $this->assertTrue($filename !== '');
        $this->assertTrue(file_exists($this->avatarStorageDirectory . $filename));

        $query = $this->database->prepare('SELECT size FROM psn100_avatars');
        $query->execute();

        $this->assertSame('l', $query->fetchColumn());
    }

    public function testReturnsEmptyStringWhenNoAvatarCanBeDownloaded(): void
    {
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => 'file:///does-not-exist-xl.png',
            'l' => 'file:///does-not-exist-l.png',
            'm' => 'file:///does-not-exist-m.png',
            's' => 'file:///does-not-exist-s.png',
        ]));

        $this->assertSame('', $filename);
    }

    public function testSkipsAvatarUrlsWithDisallowedExtensions(): void
    {
        $phpLookalikePath = $this->avatarSourcePath . '.php';
        copy($this->avatarSourcePath, $phpLookalikePath);

        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => 'file://' . $phpLookalikePath,
            'l' => 'file://' . $this->avatarSourcePath,
        ]));

        unlink($phpLookalikePath);

        $this->assertTrue(str_ends_with($filename, '.png'));
        $this->assertSame([], glob($this->avatarStorageDirectory . '*.php'));
    }

    public function testFallsBackWhenFetcherReportsFailure(): void
    {
        $requestedUrls = [];
        $imageContents = (string) file_get_contents($this->avatarSourcePath);
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
            static function (string $url) use (&$requestedUrls, $imageContents): ?string {
                $requestedUrls[] = $url;

                return str_contains($url, 'avatar-xl') ? null : $imageContents;
            },
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            'xl' => 'https://example.test/avatar-xl.png',
            'l' => 'https://example.test/avatar-l.png',
        ]));

        $this->assertSame(
            ['https://example.test/avatar-xl.png', 'https://example.test/avatar-l.png'],
            $requestedUrls
        );
        $this->assertTrue($filename !== '');
        $this->assertTrue(file_exists($this->avatarStorageDirectory . $filename));
    }

    public function testIgnoresMissingAvatarSizes(): void
    {
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory,
        );

        $filename = $synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
            's' => 'file://' . $this->avatarSourcePath,
        ]));

        $this->assertTrue($filename !== '');
    }

    public function testThrowsWhenAvatarFileCannotBeWritten(): void
    {
        $synchronizer = new PlayerAvatarSynchronizer(
            $this->database,
            new ImageHashCalculator(),
            $this->avatarStorageDirectory . 'missing-directory/',
        );

        try {
            @$synchronizer->synchronizeFromPsnUser(new PlayerAvatarSynchronizerTestUser([
                'xl' => 'file://' . $this->avatarSourcePath,
            ]));
            $this->fail('Expected a RuntimeException when the avatar cannot be written.');
        } catch (RuntimeException $exception) {
            $this->assertTrue(str_contains($exception->getMessage(), 'Unable to write avatar file'));
        }

        $query = $this->database->query('SELECT COUNT(*) FROM psn100_avatars');
        $this->assertSame(0, (int) $query->fetchColumn());
    }
}

/**
 * @param array<string, string> $avatarUrls
 */
final class PlayerAvatarSynchronizerTestUser
{
    public function __construct(private readonly array $avatarUrls)
    {
    }

    /**
     * @return array<string, string>
     */
    public function avatarUrls(): array
    {
        return $this->avatarUrls;
    }
}
