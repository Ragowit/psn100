<?php

declare(strict_types=1);

namespace PSN100\Admin;

interface GameRescanProgressListener
{
    public function onProgress(int $percent, string $message): void;
}
