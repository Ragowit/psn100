<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Closure;

final readonly class CallableTrophyMergeProgressListener implements TrophyMergeProgressListener
{
    /**
     * @param Closure(int, string):void $callback
     */
    public function __construct(private \Closure $callback)
    {
    }

    #[\Override]
    public function onProgress(int $percent, string $message): void
    {
        ($this->callback)($percent, $message);
    }
}
