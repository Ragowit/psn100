<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDOException;
use PSN100\ExecutionEnvironmentConfigurator;
use PSN100\SessionManager;
use RuntimeException;
use Throwable;

/**
 * Does something that can take minutes, and tells the page how far it has come. The answer has one JSON object per
 * line, which js/admin-task-form.js shows as they come.
 */
final readonly class AdminTaskStream
{
    /**
     * @param \Closure(string): void $write sends a line of the answer at once
     */
    public function __construct(private \Closure $write)
    {
    }

    /**
     * Begins the answer to the browser. The admin can go on with other pages meanwhile, and the work goes on if they
     * close this one.
     */
    #[\NoDiscard]
    public static function toBrowser(): self
    {
        SessionManager::release();
        ExecutionEnvironmentConfigurator::create()
            ->enableUnlimitedExecution()
            ->enableIgnoreUserAbort()
            ->configure();

        header('Content-Type: application/x-ndjson; charset=utf-8');
        // Otherwise nginx saves the answer up.
        header('X-Accel-Buffering: no');

        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        return new self(static function (string $line): void {
            // The spaces fill the other buffers on the way, so that they don't hold a short line back.
            echo $line, "\n", str_repeat(' ', 2048), "\n";
            flush();
        });
    }

    /**
     * @param \Closure(self): AdminTaskResult $task throws a RuntimeException with what the admin has to know when it
     *     can't be done
     */
    public function run(\Closure $task): void
    {
        $this->progress(0, 'Starting…');

        try {
            $result = $task($this);
        } catch (Throwable $exception) {
            $this->send(AdminStreamEventType::Error, ['message' => self::describeError($exception)]);

            return;
        }

        $this->send(AdminStreamEventType::Complete, get_object_vars($result));
    }

    public function progress(int $percent, string $message): void
    {
        $this->send(AdminStreamEventType::Progress, ['percent' => $percent, 'message' => $message]);
    }

    public function log(string $message): void
    {
        $this->send(AdminStreamEventType::Log, ['message' => $message]);
    }

    private static function describeError(Throwable $exception): string
    {
        // The errors of the database are RuntimeExceptions too, but they are not written for the admin.
        if ($exception instanceof RuntimeException && !$exception instanceof PDOException) {
            return $exception->getMessage();
        }

        error_log((string) $exception);

        return 'Something went wrong. The details are in the PHP error log.';
    }

    /**
     * @param array<string, mixed> $values
     */
    private function send(AdminStreamEventType $type, array $values): void
    {
        ($this->write)(json_encode(
            ['type' => $type, ...$values],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        ));
    }
}
