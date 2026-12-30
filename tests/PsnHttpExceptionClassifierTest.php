<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnUnauthorizedException;
use PSN100\PsnHttpExceptionClassifier;

final class PsnHttpExceptionClassifierTest extends TestCase
{
    public function testTransientFailuresSayNothingAboutThePlayer(): void
    {
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(new PsnConnectionException('Timed out')));
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(new PsnUnauthorizedException('Token expired', new PsnHttpResponse(401, [], ''))));
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(
            new RuntimeException('Wrapped', 0, new PsnConnectionException('Timed out'))
        ));

        foreach ([401, 408, 429, 500, 503] as $statusCode) {
            $this->assertTrue(PsnHttpExceptionClassifier::isTransient(
                PsnApiException::fromResponse('https://example.com/', new PsnHttpResponse($statusCode, [], ''))
            ));
        }
    }

    public function testAnswersAboutThePlayerAreNotTransient(): void
    {
        $this->assertFalse(PsnHttpExceptionClassifier::isTransient(new RuntimeException('profile is private')));

        foreach ([400, 403, 404] as $statusCode) {
            $this->assertFalse(PsnHttpExceptionClassifier::isTransient(
                PsnApiException::fromResponse('https://example.com/', new PsnHttpResponse($statusCode, [], ''))
            ));
        }
    }
}
