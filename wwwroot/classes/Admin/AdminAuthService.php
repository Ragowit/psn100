<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;

final readonly class AdminAuthService
{
    private const string SESSION_AUTHENTICATED_KEY = 'admin_authenticated';

    private const string SESSION_USERNAME_KEY = 'admin_username';

    public function __construct(
        private AdminUserRepository $adminUserRepository,
        private IpRateLimitService $rateLimits,
    ) {
    }

    #[\NoDiscard('Check whether admin authentication is configured before allowing login.')]
    public function isConfigured(): bool
    {
        return $this->adminUserRepository->hasAnyAdmin();
    }

    #[\NoDiscard('Check authentication state before granting access to admin pages.')]
    public function isAuthenticated(): bool
    {
        return ($_SESSION[self::SESSION_AUTHENTICATED_KEY] ?? false) === true;
    }

    public function getAuthenticatedUsername(): ?string
    {
        if (!$this->isAuthenticated()) {
            return null;
        }

        $username = $_SESSION[self::SESSION_USERNAME_KEY] ?? null;

        return is_string($username) && $username !== '' ? $username : null;
    }

    #[\NoDiscard('The login result must be checked before treating the session as authenticated.')]
    public function login(
        string $username,
        #[\SensitiveParameter] string $password,
        string $ipAddress,
    ): AdminLoginResult {
        // Counted before the password is checked, or many guesses at the same moment would all get past the limit.
        if (!$this->rateLimits->checkAndRecord($ipAddress, IpRateLimitBucket::AdminLogin)) {
            return AdminLoginResult::TooManyAttempts;
        }

        if (!$this->adminUserRepository->verifyCredentials($username, $password)) {
            return AdminLoginResult::WrongCredentials;
        }

        $this->rateLimits->forget($ipAddress, IpRateLimitBucket::AdminLogin);
        $_SESSION[self::SESSION_AUTHENTICATED_KEY] = true;
        $_SESSION[self::SESSION_USERNAME_KEY] = $username;
        session_regenerate_id(true);

        return AdminLoginResult::LoggedIn;
    }

    public function logout(): void
    {
        unset($_SESSION[self::SESSION_AUTHENTICATED_KEY], $_SESSION[self::SESSION_USERNAME_KEY]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
