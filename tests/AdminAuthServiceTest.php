<?php

declare(strict_types=1);

use PSN100\Admin\AdminAuthService;
use PSN100\Admin\AdminLoginResult;
use PSN100\Admin\AdminUserRepository;
use PSN100\IpRateLimitService;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/TestSession.php';

final class AdminAuthServiceTest extends MysqlTestCase
{
    private const string USERNAME = 'admin-user';

    private const string PASSWORD = 'secret-password';

    private const string IP_ADDRESS = '192.0.2.1';

    private AdminAuthService $service;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        TestSession::start();
        $this->service = new AdminAuthService(
            new AdminUserRepository($this->database),
            new IpRateLimitService($this->database)
        );
    }

    #[\Override]
    protected function tearDown(): void
    {
        TestSession::end();
    }

    public function testNobodyCanLogInUntilThereIsAnAdmin(): void
    {
        $this->assertFalse($this->service->isConfigured());
        $this->assertSame(AdminLoginResult::WrongCredentials, $this->login(self::PASSWORD));

        $this->addAdmin();

        $this->assertTrue($this->service->isConfigured());
        $this->assertSame(AdminLoginResult::LoggedIn, $this->login(self::PASSWORD));
    }

    public function testLogsInAndOut(): void
    {
        $this->addAdmin();
        $this->assertFalse($this->service->isAuthenticated());
        $sessionId = session_id();

        $this->assertSame(AdminLoginResult::LoggedIn, $this->login(self::PASSWORD));

        $this->assertTrue($this->service->isAuthenticated());
        $this->assertSame(self::USERNAME, $this->service->getAuthenticatedUsername());
        // Somebody who knew the id of the session before must not be logged in as well.
        $this->assertFalse(session_id() === $sessionId);

        $this->service->logout();

        $this->assertFalse($this->service->isAuthenticated());
        $this->assertSame(null, $this->service->getAuthenticatedUsername());
        $this->assertSame(PHP_SESSION_NONE, session_status());
    }

    public function testAWrongPasswordDoesNotLogIn(): void
    {
        $this->addAdmin();

        $this->assertSame(AdminLoginResult::WrongCredentials, $this->login('wrong-password'));
        $this->assertFalse($this->service->isAuthenticated());
        $this->assertSame(null, $this->service->getAuthenticatedUsername());
    }

    public function testAnAddressCanOnlyGuessSoManyTimes(): void
    {
        $this->addAdmin();

        for ($guess = 1; $guess <= 5; $guess++) {
            $this->assertSame(AdminLoginResult::WrongCredentials, $this->login('wrong-password'));
        }

        // Not even the right password works.
        $this->assertSame(AdminLoginResult::TooManyAttempts, $this->login(self::PASSWORD));
        $this->assertFalse($this->service->isAuthenticated());

        $this->assertSame(AdminLoginResult::LoggedIn, $this->login(self::PASSWORD, '192.0.2.2'));
    }

    public function testTheRightPasswordForgetsTheWrongOnes(): void
    {
        $this->addAdmin();

        for ($round = 1; $round <= 3; $round++) {
            for ($guess = 1; $guess <= 4; $guess++) {
                $this->assertSame(AdminLoginResult::WrongCredentials, $this->login('wrong-password'));
            }

            $this->assertSame(AdminLoginResult::LoggedIn, $this->login(self::PASSWORD));
        }
    }

    private function login(string $password, string $ipAddress = self::IP_ADDRESS): AdminLoginResult
    {
        return $this->service->login(self::USERNAME, $password, $ipAddress);
    }

    private function addAdmin(): void
    {
        $this->database
            ->prepare('INSERT INTO admin_user (username, password_hash) VALUES (?, ?)')
            ->execute([self::USERNAME, password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4])]);
    }
}
