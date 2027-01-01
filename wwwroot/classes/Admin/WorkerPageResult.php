<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerPageResult
{
    /**
     * @param list<Worker> $workers
     */
    public function __construct(
        public array $workers,
        public ?AdminNotice $notice,
        public WorkerPageSortLink $idSortLink,
        public WorkerPageSortLink $scanStartSortLink,
    ) {
    }
}
