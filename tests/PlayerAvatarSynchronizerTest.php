<?php

declare(strict_types=1);

use PSN100\Cron\PlayerAvatarSynchronizer;
use PSN100\Image\ImageDownloader;
use PSN100\Image\ImageNotSavedException;
use PSN100\Image\PerceptualHash;
use PSN100\PlayStation\UserProfile;

require_once __DIR__ . '/FakePictureServer.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TemporaryImageDirectory.php';

final class PlayerAvatarSynchronizerTest extends MysqlTestCase
{
    private const string LARGE = 'https://example.test/avatar-xl.PNG?w=440';

    private const string SMALL = 'https://example.test/avatar-s.jpg';

    private FakePictureServer $server;

    private TemporaryImageDirectory $images;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->server = new FakePictureServer();
        $this->images = new TemporaryImageDirectory();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->images->delete();
    }

    public function testTheLargestAvatarIsDownloadedOnce(): void
    {
        $avatars = ['s' => self::SMALL, 'xl' => self::LARGE];
        $expected = PerceptualHash::calculate(FakePictureServer::picture(self::LARGE)) . '.png';

        $this->assertSame($expected, $this->synchronize($avatars));
        $this->assertSame($expected, $this->synchronize($avatars));

        $this->assertSame([self::LARGE], $this->server->urls);
        $this->assertSame(['avatar/' . $expected], $this->images->files());
        $this->assertSame(
            [['size' => 'xl', 'avatar_url' => self::LARGE, 'file' => $expected]],
            $this->database->query(
                "SELECT size, avatar_url, CONCAT(md5_hash, '.', extension) AS file FROM psn100_avatars"
            )->fetchAll()
        );
    }

    public function testTheNextSizeIsUsedWhenAnAvatarCanNotBeDownloaded(): void
    {
        foreach ([null, '<html>Not a picture</html>'] as $contents) {
            $this->server->contents[self::LARGE] = $contents;

            $this->assertTrue(str_ends_with($this->synchronize(['xl' => self::LARGE, 's' => self::SMALL]), '.jpg'));
            $this->assertSame('', $this->synchronize(['xl' => self::LARGE]));
        }

        $this->assertSame('', $this->synchronize([]));
    }

    public function testTheSamePictureUnderAnotherAddressIsStoredOnce(): void
    {
        $avatar = PsnImageTestArtwork::icon(260, 260);
        $this->server->contents[self::LARGE] = PsnImageTestArtwork::png($avatar);
        $this->server->contents['https://example.test/copy.png'] = PsnImageTestArtwork::jpeg($avatar, 80);

        $filename = $this->synchronize(['xl' => self::LARGE]);

        $this->assertSame($filename, $this->synchronize(['xl' => 'https://example.test/copy.png']));
        $this->assertSame(['avatar/' . $filename], $this->images->files());
    }

    public function testOnlyFilesWithTheExtensionOfAPictureAreSaved(): void
    {
        $this->assertSame('', $this->synchronize([
            'xl' => 'https://example.test/avatar.php',
            'l' => 'https://example.test/avatar',
            'm' => 'https://example.test/avatar.svg',
            's' => 'not an address',
        ]));

        $this->assertSame([], $this->server->urls);
        $this->assertSame([], $this->images->files());
    }

    public function testAnAvatarThatCanNotBeSavedIsNotRemembered(): void
    {
        rmdir($this->images->path . 'avatar');

        try {
            $this->synchronize(['xl' => self::LARGE]);
            $this->fail('Expected the failure to be reported.');
        } catch (ImageNotSavedException) {
            $this->assertSame(0, $this->database->query('SELECT COUNT(*) FROM psn100_avatars')->fetchColumn());
        }
    }

    /**
     * @param array<string, string> $avatarUrls
     */
    private function synchronize(array $avatarUrls): string
    {
        return new PlayerAvatarSynchronizer(
            $this->database,
            new ImageDownloader($this->server),
            $this->images->open()
        )->synchronizeFromPsnUser(new UserProfile('1', 'Player', avatarUrls: $avatarUrls));
    }
}
