<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/TestSession.php';

final class CsrfTokenManagerTest extends TestCase
{
    #[\Override]
    protected function setUp(): void
    {
        TestSession::start();
    }

    #[\Override]
    protected function tearDown(): void
    {
        TestSession::end();
    }

    public function testGetTokenReturnsStableValueForScope(): void
    {
        $firstToken = CsrfTokenManager::getToken('public');
        $secondToken = CsrfTokenManager::getToken('public');

        $this->assertSame($firstToken, $secondToken);
        $this->assertTrue($firstToken !== '');
    }

    public function testValidateAcceptsMatchingToken(): void
    {
        $token = CsrfTokenManager::getToken('admin');

        $this->assertTrue(CsrfTokenManager::validate('admin', $token));
    }

    public function testValidateRejectsMismatchedToken(): void
    {
        (void) CsrfTokenManager::getToken('admin');

        $this->assertFalse(CsrfTokenManager::validate('admin', 'invalid-token'));
    }

    public function testHiddenFieldContainsCurrentToken(): void
    {
        $token = CsrfTokenManager::getToken('public');
        $field = CsrfTokenManager::hiddenField('public');

        $this->assertStringContainsString('name="_csrf_token"', $field);
        $this->assertStringContainsString('value="' . $token . '"', $field);
    }
}
