<?php

declare(strict_types=1);

// Treat every warning, notice and deprecation as a test error so PHP upgrades and
// #[\NoDiscard] misuse fail CI instead of scrolling past. Errors silenced with @
// are still skipped, because error_reporting() masks them.
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }

    throw new ErrorException($message, 0, $severity, $file, $line);
});

require __DIR__ . '/TestRunnerCommand.php';

$command = TestRunnerCommand::fromDirectory(__DIR__);

exit($command->execute());
