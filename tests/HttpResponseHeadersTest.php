<?php

declare(strict_types=1);

use PSN100\HttpResponseHeaders;

final class HttpResponseHeadersTest extends TestCase
{
    public function testSingleSuccessfulResponseIsSuccessful(): void
    {
        $this->assertTrue(HttpResponseHeaders::isFinalStatusSuccessful([
            'HTTP/1.1 200 OK',
            'Content-Type: image/png',
        ]));
    }

    public function testRedirectFollowedBySuccessIsSuccessful(): void
    {
        $this->assertTrue(HttpResponseHeaders::isFinalStatusSuccessful([
            'HTTP/1.1 302 Found',
            'Location: /image.png',
            'HTTP/1.1 200 OK',
            'Content-Type: image/png',
        ]));
    }

    public function testRedirectFollowedByNotFoundIsFailure(): void
    {
        $this->assertFalse(HttpResponseHeaders::isFinalStatusSuccessful([
            'HTTP/1.1 301 Moved Permanently',
            'Location: /missing.png',
            'HTTP/1.1 404 Not Found',
        ]));
    }

    public function testErrorStatusIsFailure(): void
    {
        $this->assertFalse(HttpResponseHeaders::isFinalStatusSuccessful(['HTTP/2 503 Service Unavailable']));
    }

    public function testMissingHeadersCountAsSuccess(): void
    {
        $this->assertTrue(HttpResponseHeaders::isFinalStatusSuccessful(null));
        $this->assertTrue(HttpResponseHeaders::isFinalStatusSuccessful([]));
    }

    public function testFinalStatusLineIsTheLastStatusInTheChain(): void
    {
        $this->assertSame(
            'HTTP/1.1 404 Not Found',
            HttpResponseHeaders::finalStatusLine([
                'HTTP/1.1 302 Found',
                'Location: /moved',
                'HTTP/1.1 404 Not Found',
                'Content-Type: text/html',
            ])
        );
        $this->assertSame(null, HttpResponseHeaders::finalStatusLine(['Content-Type: text/html']));
        $this->assertSame(null, HttpResponseHeaders::finalStatusLine(null));
    }
}
