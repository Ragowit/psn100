<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Paginator;
use PSN100\RequestParameter;
use RuntimeException;

/**
 * Lists what the log says, and deletes what the admin has dealt with.
 */
final readonly class LogPage
{
    public function __construct(private LogService $log, private int $entriesPerPage = 50)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new LogService($database));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function handle(AdminRequest $request, array $query): LogPageResult
    {
        $notice = $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => $this->deleteEntries($request))
            : null;
        $paginator = new Paginator(
            RequestParameter::toPage($query['page'] ?? null),
            $this->log->countEntries(),
            $this->entriesPerPage
        );

        return new LogPageResult($this->log->fetchEntries($paginator), $paginator, $notice);
    }

    private function deleteEntries(AdminRequest $request): AdminNotice
    {
        // The entries that are ticked are sent along with the button of a single one.
        $singleId = $request->getPostPositiveInt('delete_id');
        $ids = $singleId === null ? $request->getPostIds('delete_ids') : [$singleId];

        if ($ids === []) {
            throw new RuntimeException('Select the log entries to delete.');
        }

        return AdminNotice::success(match ($count = $this->log->deleteEntries($ids)) {
            0 => throw new RuntimeException('The log entries are already deleted.'),
            1 => '1 log entry is deleted.',
            default => sprintf('%d log entries are deleted.', $count),
        });
    }
}
