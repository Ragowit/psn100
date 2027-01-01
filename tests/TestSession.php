<?php

declare(strict_types=1);

/**
 * An empty session, for tests of code that keeps something in it.
 */
final readonly class TestSession
{
    public static function start(): void
    {
        self::end();
        session_start();
        $_SESSION = [];
    }

    public static function end(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
    }
}
