<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnApiException;
use PSN100\PlayStation\PsnConnectionException;
use PSN100\PlayStation\PsnHttpResponse;
use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\PsnLogin;
use PSN100\PlayStation\PsnLoginRejectedException;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/TestCase.php';

final class PsnLoginTest extends TestCase
{
    private const string TOKEN_URL = 'https://ca.account.sony.com/api/authz/v3/oauth/token';
    private const array TOKENS = [
        'access_token' => 'access',
        'expires_in' => 3599,
        'refresh_token' => 'next-refresh',
        'refresh_token_expires_in' => 5183999,
    ];

    public function testNpssoIsExchangedForTokens(): void
    {
        $transport = new FakePsnHttpTransport([
            $this->redirect('com.scee.psxandroid.scecompcall://redirect/?code=v3.a%2Fb&cid=1'),
            FakePsnHttpTransport::json(self::TOKENS),
        ]);
        $login = new PsnLogin($transport);
        $login->loginWithNpsso('my npsso;');

        $this->assertSame(['access', 'next-refresh'], [$login->accessToken(), $login->refreshToken()]);
        $this->assertSame(
            'https://ca.account.sony.com/api/authz/v3/oauth/authorize?access_type=offline'
                . '&client_id=09515159-7237-4370-9b40-3806e67c0891'
                . '&redirect_uri=com.scee.psxandroid.scecompcall%3A%2F%2Fredirect'
                . '&response_type=code&scope=psn%3Amobile.v2.core%20psn%3Aclientapp',
            $transport->urls[0],
        );
        $this->assertSame('npsso=my%20npsso%3B', $transport->headers[0]['Cookie']);
        $this->assertSame(self::TOKEN_URL, $transport->urls[1]);
        $this->assertSame(
            'Basic MDk1MTUxNTktNzIzNy00MzcwLTliNDAtMzgwNmU2N2MwODkxOnVjUGprYTV0bnRCMktxc1A=',
            $transport->headers[1]['Authorization'],
        );
        $this->assertSame([[
            'grant_type' => 'authorization_code',
            'code' => 'v3.a/b',
            'redirect_uri' => 'com.scee.psxandroid.scecompcall://redirect',
            'token_format' => 'jwt',
        ]], $transport->forms);
    }

    public function testRefreshTokenIsExchangedForTokens(): void
    {
        $transport = new FakePsnHttpTransport([FakePsnHttpTransport::json(self::TOKENS)]);
        $login = new PsnLogin($transport);
        $login->loginWithRefreshToken('old-refresh');

        $this->assertSame(['access', 'next-refresh'], [$login->accessToken(), $login->refreshToken()]);
        $this->assertSame([self::TOKEN_URL], $transport->urls);
        $this->assertSame([[
            'grant_type' => 'refresh_token',
            'refresh_token' => 'old-refresh',
            'scope' => 'psn:mobile.v2.core psn:clientapp',
            'token_format' => 'jwt',
        ]], $transport->forms);
    }

    public function testNpssoIsRejectedWhenSonyRedirectsWithoutCode(): void
    {
        $answers = [
            $this->redirect('com.scee.psxandroid.scecompcall://redirect?error=login_required&error_code=4165'),
            $this->redirect('https://my.account.sony.com/sonyacct/signin/'),
            new PsnHttpResponse(302, [], ''),
            new PsnHttpResponse(200, [], '<html></html>'),
        ];

        foreach ($answers as $answer) {
            $this->assertLoginFails(PsnLoginRejectedException::class, [$answer], 'loginWithNpsso');
        }
    }

    public function testFailuresAreNotRetried(): void
    {
        $dropped = new PsnConnectionException('Connection reset');

        foreach (['loginWithNpsso', 'loginWithRefreshToken'] as $method) {
            $this->assertLoginFails(PsnConnectionException::class, [$dropped], $method);
            $outage = $this->assertLoginFails(PsnApiException::class, [new PsnHttpResponse(503, [], '')], $method);
            $this->assertTrue($outage instanceof PsnApiException && $outage->isTransient());
        }

        $refusal = $this->assertLoginFails(
            PsnApiException::class,
            [FakePsnHttpTransport::json(['error' => 'invalid_grant'], 400)],
            'loginWithRefreshToken',
        );
        $this->assertTrue($refusal instanceof PsnApiException && !$refusal->isTransient());
    }

    public function testAnswerWithoutAccessTokenIsInvalid(): void
    {
        foreach ([FakePsnHttpTransport::json([]), new PsnHttpResponse(200, [], '<html>')] as $answer) {
            $this->assertLoginFails(PsnInvalidResponseException::class, [$answer], 'loginWithRefreshToken');
        }
    }

    public function testALoginIsFreshDuringTheFirstHalfOfItsLife(): void
    {
        $lifetimes = [[3599, true], [2, true], [1, false], [0, false], [null, false]];

        foreach ($lifetimes as [$lifetime, $isFresh]) {
            $login = new PsnLogin(new FakePsnHttpTransport([
                FakePsnHttpTransport::json(['expires_in' => $lifetime] + self::TOKENS),
            ]));
            $this->assertFalse($login->isFresh());

            $login->loginWithRefreshToken('refresh');

            $this->assertSame($isFresh, $login->isFresh(), var_export($lifetime, true));
        }
    }

    public function testAccessTokenNeedsALogin(): void
    {
        try {
            (void) new PsnLogin(new FakePsnHttpTransport([]))->accessToken();
            $this->fail('Expected a LogicException.');
        } catch (LogicException $exception) {
            $this->assertSame('Log in first.', $exception->getMessage());
        }
    }

    private function redirect(string $location): PsnHttpResponse
    {
        return new PsnHttpResponse(302, ['location' => $location], '');
    }

    /**
     * @param class-string<Throwable> $expected
     * @param list<PsnHttpResponse|PsnConnectionException> $answers
     */
    private function assertLoginFails(string $expected, array $answers, string $method): Throwable
    {
        $transport = new FakePsnHttpTransport($answers);

        try {
            new PsnLogin($transport)->$method('secret-credential');
        } catch (Throwable $exception) {
            $this->assertTrue($exception instanceof $expected, $exception::class);
            $this->assertFalse(str_contains($exception->getMessage(), 'secret-credential'));
            $this->assertCount(1, $transport->urls);

            return $exception;
        }

        $this->fail('Expected the login to fail.');
    }
}
