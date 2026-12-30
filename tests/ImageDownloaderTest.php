<?php

declare(strict_types=1);

use PSN100\Image\ImageDownloader;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class ImageDownloaderTest extends TestCase
{
    private const string URL = 'https://image.api.playstation.com/trophy/np/NPWR10000_00/icon.PNG';

    private FakePsnHttpTransport $transport;

    /** @var list<int> */
    private array $sleeps = [];

    public function testAPictureIsDownloaded(): void
    {
        $this->assertSame('picture', $this->download([new PsnHttpResponse(200, [], 'picture')]));
        $this->assertSame([self::URL], $this->transport->urls);
        // An empty value makes cURL leave out its own Accept header, which Sony may choose the file format by.
        $this->assertSame([['Accept' => '']], $this->transport->headers);
        $this->assertSame([], $this->sleeps);
    }

    public function testAFailureThatMayPassIsTriedOnceMore(): void
    {
        $failures = [
            new PsnConnectionException('Connection reset'),
            new PsnHttpResponse(503, [], 'Try later'),
            new PsnHttpResponse(429, [], ''),
            new PsnHttpResponse(200, [], ''),
        ];

        foreach ($failures as $failure) {
            $this->assertSame('picture', $this->download([$failure, new PsnHttpResponse(200, [], 'picture')]));
            $this->assertSame([3], $this->sleeps);
            $this->assertSame(null, $this->download([$failure, $failure]));
        }
    }

    public function testAPictureThatDoesNotExistIsNotAskedForAgain(): void
    {
        $this->assertSame(null, $this->download([new PsnHttpResponse(404, [], 'Not found')]));
        $this->assertCount(1, $this->transport->urls);
    }

    public function testWithoutAnAddressNothingIsRequested(): void
    {
        $this->assertSame(null, $this->download([], ''));
        $this->assertSame([], $this->transport->urls);
    }

    /**
     * @param list<PsnHttpResponse|PsnConnectionException> $answers
     */
    private function download(array $answers, string $url = self::URL): ?string
    {
        $this->transport = new FakePsnHttpTransport($answers);
        $this->sleeps = [];

        return new ImageDownloader($this->transport, function (int $seconds): void {
            $this->sleeps[] = $seconds;
        })->download($url);
    }
}
