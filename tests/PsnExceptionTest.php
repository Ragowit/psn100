<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\PsnLoginRejectedException;

require_once __DIR__ . '/TestCase.php';

final class PsnExceptionTest extends TestCase
{
    public function testFailuresThatSayNothingAboutThePlayerAreTransient(): void
    {
        foreach ([401, 408, 429, 500, 503] as $statusCode) {
            $this->assertTrue(self::fromStatus($statusCode)->isTransient(), "Status {$statusCode}");
        }

        foreach ([400, 403, 404, 415] as $statusCode) {
            $this->assertFalse(self::fromStatus($statusCode)->isTransient(), "Status {$statusCode}");
        }

        $this->assertTrue(new PsnConnectionException('Operation timed out', true)->isTransient());
        $this->assertTrue(new PsnInvalidResponseException('No JSON.')->isTransient());
        $this->assertFalse(new PsnLoginRejectedException('Sony did not accept the NPSSO.')->isTransient());
    }

    public function testAnAnswerThatCanNotBeUsedCanBeDueToThePlayer(): void
    {
        $this->assertTrue(self::fromStatus(500)->isUnusableAnswer());
        $this->assertTrue(new PsnInvalidResponseException('No JSON.')->isUnusableAnswer());

        $this->assertFalse(self::fromStatus(429)->isUnusableAnswer());
        $this->assertFalse(self::fromStatus(403)->isUnusableAnswer());
        $this->assertFalse(new PsnConnectionException('Operation timed out', true)->isUnusableAnswer());
        $this->assertFalse(new PsnLoginRejectedException('Sony did not accept the NPSSO.')->isUnusableAnswer());
    }

    private static function fromStatus(int $statusCode): PsnException
    {
        return PsnApiException::fromResponse('https://example.test', new PsnHttpResponse($statusCode, [], '{}'));
    }
}
