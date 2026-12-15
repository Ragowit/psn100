<?php

declare(strict_types=1);

namespace PSN100\Admin;

interface TrophyMergeProgressListener
{
    public function onProgress(int $percent, string $message): void;
}
