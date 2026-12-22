<?php

declare(strict_types=1);

namespace PSN100;

final readonly class SessionManager
{
    public static function ensureStarted(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            return;
        }

        $isSecure = RequestParameter::toBool($_SERVER['HTTPS'] ?? null)
            || (($_SERVER['SERVER_PORT'] ?? '') === '443');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');

        session_start();
    }

    /**
     * Save the session and let go of its lock, so the visitor's other requests do not wait for
     * this one. Call it before long work that no longer writes to the session.
     */
    public static function release(): void
    {
        if (self::isActive()) {
            session_write_close();
        }
    }

    public static function isActive(): bool
    {
        return session_status() === PHP_SESSION_ACTIVE;
    }
}
