<?php

declare(strict_types=1);

namespace PSN100\Admin;

interface CommandExecutorInterface
{
    /**
     * @param array<int, string> $command
     */
    public function run(array $command): CommandExecutionResult;
}
