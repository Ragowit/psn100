<?php

declare(strict_types=1);

use PSN100\Admin\AdminTaskStream;

/**
 * What an admin page receives while something is done for it.
 */
final readonly class AdminTaskEvents
{
    /**
     * @param \Closure(AdminTaskStream): PSN100\Admin\AdminTaskResult $task
     * @return list<array<string, mixed>>
     */
    public static function of(\Closure $task): array
    {
        $events = [];
        new AdminTaskStream(static function (string $line) use (&$events): void {
            $events[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
        })->run($task);

        return $events;
    }
}
