<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\HttpMethod;
use PSN100\Paginator;
use PSN100\RequestParameter;

final readonly class LogPage
{
    public function __construct(
        private LogService $logService,
        private int $entriesPerPage = 50,
    ) {
    }

    /**
     * @param array<string, mixed> $queryParameters
     * @param array<string, mixed> $postData
     */
    public function handle(array $queryParameters, array $postData, string $method): LogPageResult
    {
        $successMessage = null;
        $errorMessage = null;

        if (HttpMethod::fromMixed($method)->isPost()) {
            $deletionRequest = LogDeletionRequest::fromPostData($postData);

            if ($deletionRequest->hasError()) {
                $errorMessage = $deletionRequest->getErrorMessage();
            } elseif ($deletionRequest->isSingleDeletion()) {
                $deleteId = $deletionRequest->getSingleDeletionId();

                if ($deleteId !== null) {
                    $deleted = $this->logService->deleteLogById($deleteId);

                    if ($deleted) {
                        $successMessage = sprintf('Log entry %d deleted successfully.', $deleteId);
                    } else {
                        $errorMessage = sprintf('Log entry %d could not be found.', $deleteId);
                    }
                }
            } elseif ($deletionRequest->isBulkDeletion()) {
                $deleteIds = $deletionRequest->getBulkDeletionIds();

                $deletedCount = $this->logService->deleteLogsByIds($deleteIds);

                if ($deletedCount === 0) {
                    $errorMessage = 'No matching log entries were found for the selected IDs.';
                } else {
                    $entryLabel = $deletedCount === 1 ? 'log entry' : 'log entries';

                    if ($deletedCount === count($deleteIds)) {
                        $successMessage = sprintf(
                            'Deleted %d %s (IDs: %s).',
                            $deletedCount,
                            $entryLabel,
                            implode(', ', $deleteIds)
                        );
                    } else {
                        $successMessage = sprintf(
                            'Deleted %d %s. Some selected entries may no longer exist.',
                            $deletedCount,
                            $entryLabel
                        );
                    }
                }
            }
        }

        $paginator = new Paginator(
            RequestParameter::toPage($queryParameters['page'] ?? null),
            $this->logService->countEntries(),
            $this->entriesPerPage
        );

        return new LogPageResult(
            $this->logService->fetchEntries($paginator),
            $paginator,
            $successMessage,
            $errorMessage
        );
    }
}
