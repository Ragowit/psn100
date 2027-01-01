<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestDatabase.php';

/**
 * Opens a page in a PHP process of its own, as a web server does.
 */
final readonly class PageProcess
{
    private const string LOG_IN = 'session_start();'
        . 'register_shutdown_function(session_destroy(...));'
        . '$_SESSION = ["admin_authenticated" => true, "csrf_token_admin" => "token"];';

    /**
     * @param string $page where its file is in wwwroot
     * @param array<string, mixed> $query
     * @return string the HTML, and what PHP has to complain about
     */
    public static function open(string $page, array $query, bool $isAdmin = false): string
    {
        return self::run($page, sprintf('$_GET = %s; %s', var_export($query, true), $isAdmin ? self::LOG_IN : ''));
    }

    /**
     * Sends a form to an admin page.
     *
     * @param array<string, string> $fields
     * @return string the HTML, and what PHP has to complain about
     */
    public static function send(string $page, array $fields): string
    {
        return self::run($page, sprintf(
            '$_POST = %s; $_SERVER["REQUEST_METHOD"] = "POST"; %s',
            var_export([...$fields, '_csrf_token' => 'token'], true),
            self::LOG_IN
        ));
    }

    private static function run(string $page, string $request): string
    {
        $code = sprintf(
            '$_SERVER["REMOTE_ADDR"] = "192.0.2.1"; %s require %s;',
            $request,
            var_export(dirname(__DIR__) . '/wwwroot/' . $page, true)
        );
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            null,
            MysqlTestDatabase::processEnvironment()
        );

        if (!is_resource($process)) {
            throw new RuntimeException('PHP could not be started.');
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return proc_close($process) === 0
            ? $output
            : throw new RuntimeException("{$page} ended with an error: {$output}");
    }
}
