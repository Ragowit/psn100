<?php

declare(strict_types=1);

require_once __DIR__ . '/MysqlTestDatabase.php';

/**
 * Opens a page in a PHP process of its own, as a web server does.
 */
final readonly class PageProcess
{
    private const string LOG_IN = <<<'PHP'
        session_start();
        $_SESSION = ['admin_authenticated' => true, 'csrf_token_admin' => 'token'];
        // A page that takes long closes the session, and leaves its file behind.
        register_shutdown_function(static fn (): bool => session_status() === PHP_SESSION_ACTIVE
            ? session_destroy()
            : unlink((session_save_path() ?: sys_get_temp_dir()) . '/sess_' . session_id()));
        PHP;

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
     * Opens an address of the site, such as /game/123 or /changelog?page=2.
     *
     * @return string the HTML, and what PHP has to complain about
     */
    public static function visit(string $path): string
    {
        return self::run('index.php', self::describeAddress($path));
    }

    /**
     * Opens an address that is not necessarily a page.
     *
     * @param string $script the file in wwwroot that answers
     * @return array{int, string} the status code and the contents
     */
    public static function request(string $path, string $script = 'index.php'): array
    {
        $output = self::run($script, self::describeAddress($path)
            . ' register_shutdown_function(static function (): void { echo "\n", http_response_code() ?: 200; });');
        $end = (int) strrpos($output, "\n");

        return [(int) substr($output, $end + 1), substr($output, 0, $end)];
    }

    /**
     * Sends a form to an admin page.
     *
     * @param array<string, string|list<string>> $fields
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

    private static function describeAddress(string $path): string
    {
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);

        return sprintf('$_SERVER["REQUEST_URI"] = %s; $_GET = %s;', var_export($path, true), var_export($query, true));
    }

    private static function run(string $page, string $request): string
    {
        $file = dirname(__DIR__) . '/wwwroot/' . $page;
        $code = sprintf(
            '$_SERVER["REMOTE_ADDR"] = "192.0.2.1"; %s require %s;',
            $request,
            var_export($file, true)
        );
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=stderr', '-r', $code],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            dirname($file),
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
