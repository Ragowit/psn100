<?php

declare(strict_types=1);

namespace PSN100\Admin;

interface CommandExecutorInterface
{
    /**
     * @param list<string> $command
     */
    public function run(array $command): CommandExecutionResult;
}
