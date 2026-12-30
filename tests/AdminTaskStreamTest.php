<?php

declare(strict_types=1);

use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Catalog\CatalogChange;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/TestCase.php';

final class AdminTaskStreamTest extends TestCase
{
    public function testTheAdminSeesHowFarItHasComeAndTheResult(): void
    {
        $events = AdminTaskEvents::of(static function (AdminTaskStream $stream): AdminTaskResult {
            $stream->progress(50, 'Halfway…');
            $stream->log('A picture is missing.');

            return new AdminTaskResult(
                'Done.',
                ['Look at "ö".'],
                [new CatalogChange('Trophy Title', 'Detail', null, "New\ntext")]
            );
        });

        $this->assertSame(
            [
                ['type' => 'progress', 'percent' => 0, 'message' => 'Starting…'],
                ['type' => 'progress', 'percent' => 50, 'message' => 'Halfway…'],
                ['type' => 'log', 'message' => 'A picture is missing.'],
                [
                    'type' => 'complete',
                    'message' => 'Done.',
                    'notes' => ['Look at "ö".'],
                    'changes' => [[
                        'context' => 'Trophy Title',
                        'field' => 'Detail',
                        'previous' => null,
                        'current' => "New\ntext",
                    ]],
                ],
            ],
            $events
        );
    }

    public function testTheAdminSeesWhyItCanNotBeDone(): void
    {
        $this->assertSame(
            ['type' => 'error', 'message' => 'There is no game with id 7.'],
            $this->failWith(new RuntimeException('There is no game with id 7.'))
        );
    }

    public function testOtherErrorsAreForTheErrorLog(): void
    {
        $errorLog = (string) tempnam(sys_get_temp_dir(), 'psn100-');
        $previous = ini_set('error_log', $errorLog);

        try {
            foreach ([new PDOException('Table is gone.'), new TypeError('Not a number.')] as $error) {
                $this->assertSame(
                    ['type' => 'error', 'message' => 'Something went wrong. The details are in the PHP error log.'],
                    $this->failWith($error)
                );
                $this->assertStringContainsString($error->getMessage(), (string) file_get_contents($errorLog));
            }
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($errorLog);
        }
    }

    public function testTheBrowserGetsEveryLineAtOnce(): void
    {
        // Runs in its own process because the test runner has already sent output.
        $script = sprintf(
            <<<'PHP'
            require %s;
            session_save_path(sys_get_temp_dir());
            PSN100\SessionManager::ensureStarted();
            ob_start();
            $stream = PSN100\Admin\AdminTaskStream::toBrowser();
            $state = [ob_get_level(), PSN100\SessionManager::isActive(), ignore_user_abort()];
            unlink(session_save_path() . '/sess_' . session_id());
            $stream->log('A line.');
            echo json_encode($state);
            PHP,
            var_export(__DIR__ . '/../wwwroot/autoload.php', true)
        );

        $output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script) . ' 2>&1');

        [$line, $padding, $state] = explode("\n", $output);
        $this->assertSame('{"type":"log","message":"A line."}', $line);
        $this->assertSame(str_repeat(' ', 2048), $padding);
        // The other pages of the admin don't have to wait for the session, and closing this one stops nothing.
        $this->assertSame('[0,false,1]', $state);
    }

    /**
     * @return array<string, mixed> the last that the page receives
     */
    private function failWith(Throwable $error): array
    {
        $events = AdminTaskEvents::of(static fn (): never => throw $error);
        $this->assertCount(2, $events);

        return $events[1];
    }
}
