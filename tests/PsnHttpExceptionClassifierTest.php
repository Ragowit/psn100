<?php

declare(strict_types=1);

use GuzzleHttp\Exception\TransferException;
use PSN100\PsnHttpExceptionClassifier;
use Tustin\Haste\Exception\UnauthorizedHttpException;

require_once __DIR__ . '/PsnClientStubs.php';

if (!class_exists('Tustin\\Haste\\Exception\\NotFoundHttpException')) {
    eval('namespace Tustin\\Haste\\Exception; final class NotFoundHttpException extends \RuntimeException {}');
}

final class PsnHttpExceptionClassifierTest extends TestCase
{
    public function testDetermineStatusCodeReadsStatusFromResponse(): void
    {
        $exception = new ClassifierStubHttpException(
            new ClassifierStubResponse(404)
        );

        $this->assertSame(404, PsnHttpExceptionClassifier::determineStatusCode($exception));
    }

    public function testDetermineStatusCodeFallsBackToExceptionCode(): void
    {
        $exception = new RuntimeException('Forbidden', 403);

        $this->assertSame(403, PsnHttpExceptionClassifier::determineStatusCode($exception));
    }

    public function testDetermineStatusCodeWalksPreviousExceptions(): void
    {
        $inner = new RuntimeException('Not found', 404);
        $outer = new RuntimeException('Wrapped', 0, $inner);

        $this->assertSame(404, PsnHttpExceptionClassifier::determineStatusCode($outer));
    }

    public function testShouldRetryWithDifferentServiceNameForClientErrors(): void
    {
        $this->assertTrue(
            PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName(
                new RuntimeException('Bad request', 400)
            )
        );
        $this->assertTrue(
            PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName(
                new RuntimeException('Forbidden', 403)
            )
        );
        $this->assertTrue(
            PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName(
                new RuntimeException('Not found', 404)
            )
        );
    }

    public function testShouldNotRetryWithDifferentServiceNameForOtherStatusCodes(): void
    {
        $this->assertFalse(
            PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName(
                new RuntimeException('Server error', 500)
            )
        );
    }

    public function testShouldRetryWithDifferentServiceNameForKnownHttpExceptionTypes(): void
    {
        $this->assertTrue(
            PsnHttpExceptionClassifier::shouldRetryWithDifferentServiceName(
                new \Tustin\Haste\Exception\NotFoundHttpException('Not found')
            )
        );
    }

    public function testIsRetryableKnownHttpExceptionWalksPreviousExceptions(): void
    {
        $inner = new \Tustin\Haste\Exception\NotFoundHttpException('Not found');
        $outer = new RuntimeException('Wrapped', 0, $inner);

        $this->assertTrue(PsnHttpExceptionClassifier::isRetryableKnownHttpException($outer));
    }

    public function testTransientFailuresSayNothingAboutThePlayer(): void
    {
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(new TransferException('Timed out')));
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(new UnauthorizedHttpException('Token expired')));
        $this->assertTrue(PsnHttpExceptionClassifier::isTransient(
            new RuntimeException('Wrapped', 0, new TransferException('Timed out'))
        ));

        foreach ([401, 408, 429, 500, 503] as $statusCode) {
            $this->assertTrue(PsnHttpExceptionClassifier::isTransient(
                new ClassifierStubHttpException(new ClassifierStubResponse($statusCode))
            ));
        }
    }

    public function testAnswersAboutThePlayerAreNotTransient(): void
    {
        $this->assertFalse(PsnHttpExceptionClassifier::isTransient(new RuntimeException('profile is private')));

        foreach ([400, 403, 404] as $statusCode) {
            $this->assertFalse(PsnHttpExceptionClassifier::isTransient(
                new ClassifierStubHttpException(new ClassifierStubResponse($statusCode))
            ));
        }
    }
}

final class ClassifierStubResponse
{
    public function __construct(private readonly int $statusCode)
    {
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

final class ClassifierStubHttpException extends RuntimeException
{
    public function __construct(private readonly ClassifierStubResponse $response)
    {
        parent::__construct('HTTP error');
    }

    public function getResponse(): ClassifierStubResponse
    {
        return $this->response;
    }
}
