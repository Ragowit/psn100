<?php

declare(strict_types=1);

use PSN100\Image\Thumbnail;
use PSN100\Image\ThumbnailResponse;

require_once __DIR__ . '/PageProcess.php';
require_once __DIR__ . '/PsnImageTestArtwork.php';
require_once __DIR__ . '/TemporaryImageDirectory.php';
require_once __DIR__ . '/TestCase.php';

final class ThumbnailResponseTest extends TestCase
{
    private TemporaryImageDirectory $images;

    private string $picture;

    protected function setUp(): void
    {
        $this->images = new TemporaryImageDirectory();
        $this->picture = PsnImageTestArtwork::png(PsnImageTestArtwork::flatIcon(440, 440));
    }

    protected function tearDown(): void
    {
        $this->images->delete();
        http_response_code(200);
    }

    public function testAThumbnailCanBeKeptForAYear(): void
    {
        foreach (['avatar/00ff.png', 'group/00ff.jpg', 'title/00ff.gif', 'trophy/00ff.png'] as $file) {
            $this->images->open()->write($file, $this->picture);
            $response = $this->request("/thumbnail/{$file}");

            $this->assertSame(200, $response?->statusCode);
            $this->assertSame([
                'Content-Type' => 'image/webp',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ], $response->headers);
            $this->assertSame(Thumbnail::create($this->picture), $response->contents);
        }
    }

    public function testAPictureThatCannotBeReadIsShownAsItIs(): void
    {
        $this->images->open()->write('title/00ff.png', 'Something that only the browser can read');
        $response = $this->request('/thumbnail/title/00ff.png');

        $this->assertSame(302, $response?->statusCode);
        $this->assertSame(['Location' => '/img/title/00ff.png'], $response->headers);
        $this->assertSame('', $response->contents);
    }

    public function testOnlyTheStoredPicturesHaveThumbnails(): void
    {
        foreach (['trophy/00ff.png', 'reward/00ff.png'] as $file) {
            $this->images->open()->write($file, $this->picture);
        }

        foreach (
            [
                '/thumbnail/',
                '/thumbnail/trophy/',
                '/thumbnail/trophy/none.png',
                '/thumbnail/title/00ff.png',
                '/thumbnail/reward/00ff.png',
                '/thumbnail/title/../trophy/00ff.png',
                '/thumbnail/title/thumbnail/trophy/00ff.png',
                '/thumbnail/trophy/%30%30ff.png',
                // Every address is kept on its own, so there must not be more than one for a picture.
                '/thumbnail/trophy/00ff.png?1',
                '/thumbnail//trophy/00ff.png',
                "/thumbnail/trophy/00ff.png\n",
                '/thumbnail/trophy/00ff.png/',
            ] as $address
        ) {
            $response = $this->request($address);

            $this->assertSame([$address, 404, [], ''], [
                $address,
                $response?->statusCode,
                $response?->headers,
                $response?->contents,
            ]);
        }
    }

    public function testOtherAddressesAreNotForThumbnails(): void
    {
        $this->images->open()->write('trophy/00ff.png', $this->picture);

        foreach (['', '/', '/thumbnail', '/thumbnails/trophy/00ff.png', '/img/trophy/00ff.png', '/game/1/thumbnail/'] as $address) {
            $this->assertSame(null, $this->request($address));
        }
    }

    public function testTheContentsAreSentWithTheStatusCode(): void
    {
        $this->images->open()->write('trophy/00ff.png', $this->picture);

        foreach (['trophy/00ff.png' => 200, 'trophy/none.png' => 404] as $file => $statusCode) {
            $response = $this->request("/thumbnail/{$file}");
            ob_start();
            $response?->send();

            $this->assertSame([$response?->contents, $statusCode], [ob_get_clean(), http_response_code()]);
        }
    }

    public function testTheSiteAnswersTheRequests(): void
    {
        // Any other address that doesn't exist gets the site's page about it.
        $this->assertSame([404, ''], PageProcess::request('/thumbnail/trophy/none.png'));
    }

    private function request(string $address): ?ThumbnailResponse
    {
        return ThumbnailResponse::to($address, $this->images->open());
    }
}
