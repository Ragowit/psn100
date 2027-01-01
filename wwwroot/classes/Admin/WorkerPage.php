<?php

declare(strict_types=1);

namespace PSN100\Admin;

use RuntimeException;

final readonly class WorkerPage
{
    public function __construct(private WorkerService $workerService)
    {
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function handle(array $queryParameters, AdminRequest $request): WorkerPageResult
    {
        $sortField = WorkerSortField::fromMixed($queryParameters['sort'] ?? null);
        $sortDirection = WorkerSortDirection::fromMixed($queryParameters['direction'] ?? null);
        $notice = $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => AdminNotice::success($this->processAction($request)))
            : null;

        return new WorkerPageResult(
            $this->workerService->fetchWorkers($sortField, $sortDirection),
            $notice,
            $this->createSortLink(WorkerSortField::Id, $sortField, $sortDirection),
            $this->createSortLink(WorkerSortField::ScanStart, $sortField, $sortDirection)
        );
    }

    private function processAction(AdminRequest $request): string
    {
        return match (WorkerAction::tryFrom($request->getPostString('action'))) {
            WorkerAction::UpdateNpsso => $this->saveCredential($request, WorkerCredentialField::Npsso),
            WorkerAction::UpdateRefreshToken => $this->saveCredential($request, WorkerCredentialField::RefreshToken),
            WorkerAction::RestartWorker => $this->restartWorker($request),
            WorkerAction::RestartAllWorkers => $this->restartAllWorkers(),
            null => throw new RuntimeException('Unsupported action requested.'),
        };
    }

    private function saveCredential(AdminRequest $request, WorkerCredentialField $field): string
    {
        $workerId = $request->getPostPositiveInt('worker_id')
            ?? throw new RuntimeException('Invalid worker selected.');
        $credential = $request->getPostString($field->value);

        if ($credential === '') {
            throw new RuntimeException(sprintf('The %s cannot be empty.', $field->label()));
        }

        if (strlen($credential) > $field->maxLength()) {
            throw new RuntimeException(
                sprintf('The %s must be %d characters or fewer.', $field->label(), $field->maxLength())
            );
        }

        if (!$this->workerService->saveWorkerCredential($workerId, $field, $credential)) {
            throw new RuntimeException(sprintf('There is no worker #%d.', $workerId));
        }

        return sprintf('Worker %s updated successfully.', $field->label());
    }

    private function restartWorker(AdminRequest $request): string
    {
        $workerId = $request->getPostPositiveInt('worker_id')
            ?? throw new RuntimeException('Invalid worker selected for restart.');

        return self::describeRestart(
            $this->workerService->restartWorker($workerId),
            sprintf('Worker #%d restart signal sent successfully.', $workerId),
            sprintf('No running process matched worker #%d. It may already be stopped.', $workerId),
            sprintf('Unable to restart worker #%d', $workerId)
        );
    }

    private function restartAllWorkers(): string
    {
        return self::describeRestart(
            $this->workerService->restartAllWorkers(),
            'All workers received the restart signal.',
            'No worker processes matched the restart request. They may already be stopped.',
            'Unable to restart all workers'
        );
    }

    private static function describeRestart(
        CommandExecutionResult $result,
        string $restarted,
        string $notRunning,
        string $failed,
    ): string {
        $exitCode = $result->getExitCode();
        $output = trim($result->getOutput());

        return match ($exitCode) {
            0 => trim("{$restarted} {$output}"),
            // This is how pkill says that it found nothing to stop.
            1 => throw new RuntimeException($notRunning),
            default => throw new RuntimeException(trim("{$failed} (exit code {$exitCode}). {$output}")),
        };
    }

    private function createSortLink(
        WorkerSortField $field,
        WorkerSortField $currentField,
        WorkerSortDirection $currentDirection
    ): WorkerPageSortLink {
        $isActive = $field === $currentField;
        $indicator = $isActive ? $currentDirection->indicator() : '';
        $nextDirection = $isActive ? $currentDirection->toggled() : WorkerSortDirection::Asc;

        $query = [
            'sort' => $field->value,
            'direction' => $nextDirection->value,
        ];

        return new WorkerPageSortLink('?' . http_build_query($query), $indicator);
    }
}
