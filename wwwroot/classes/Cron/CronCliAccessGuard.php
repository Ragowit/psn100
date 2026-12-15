<?php

declare(strict_types=1);

namespace PSN100\Cron;

/**
 * Ensures cron entry scripts cannot be executed over HTTP.
 *
 * nginx also denies web access to /cron (see DEPLOYMENT.md). This guard
 * covers the PHP built-in server, misconfigured virtual hosts, and other SAPIs.
 */
final readonly class CronCliAccessGuard
{
    public static function requireCliExecution(): void
    {
        if (self::isCli()) {
            return;
        }

        self::respondForbidden();
    }

    /**
     * @param array<string, mixed> $serverParameters
     */
    public static function denyWebCronScriptAccess(array $serverParameters = []): void
    {
        if (self::isCli()) {
            return;
        }

        if (!self::isCronScriptRequest($serverParameters)) {
            return;
        }

        self::respondForbidden();
    }

    /**
     * @param array<string, mixed> $serverParameters
     */
    public static function isCronScriptRequest(array $serverParameters): bool
    {
        $scriptName = $serverParameters['SCRIPT_NAME'] ?? $serverParameters['PHP_SELF'] ?? '';

        if (!is_string($scriptName) || $scriptName === '') {
            return false;
        }

        return str_contains($scriptName, '/cron/');
    }

    private static function isCli(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }

    private static function respondForbidden(): never
    {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
        }

        echo 'Forbidden';
        exit;
    }
}
