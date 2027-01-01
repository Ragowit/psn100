<?php

declare(strict_types=1);

namespace PSN100\Admin;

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

        [$successMessage, $errorMessage] = $request->isPost()
            ? $this->processAction($request)
            : [null, null];

        $workers = $this->workerService->fetchWorkers($sortField, $sortDirection);

        $sortLinks = [
            WorkerSortField::Id->value => $this->createSortLink(WorkerSortField::Id, $sortField, $sortDirection),
            WorkerSortField::ScanStart->value => $this->createSortLink(
                WorkerSortField::ScanStart,
                $sortField,
                $sortDirection
            ),
        ];

        return new WorkerPageResult(
            $workers,
            $successMessage,
            $errorMessage,
            $sortLinks
        );
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function processAction(AdminRequest $request): array
    {
        $action = WorkerAction::tryFromMixed($request->getPostString('action'));

        return match ($action) {
            WorkerAction::UpdateNpsso => $this->processCredential($request, WorkerCredentialField::Npsso),
            WorkerAction::UpdateRefreshToken => $this->processCredential($request, WorkerCredentialField::RefreshToken),
            WorkerAction::RestartWorker => $this->processRestartWorker($request),
            WorkerAction::RestartAllWorkers => $this->processRestartAllWorkers(),
            null => [null, 'Unsupported action requested.'],
        };
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function processCredential(AdminRequest $request, WorkerCredentialField $field): array
    {
        $workerId = $request->getPostPositiveInt('worker_id');

        if ($workerId === null) {
            return [null, 'Invalid worker selected.'];
        }

        $credential = $request->getPostString($field->value);

        if ($credential === '') {
            return [null, sprintf('The %s cannot be empty.', $field->label())];
        }

        if (strlen($credential) > $field->maxLength()) {
            return [null, sprintf('The %s must be %d characters or fewer.', $field->label(), $field->maxLength())];
        }

        return $this->workerService->saveWorkerCredential($workerId, $field, $credential)
            ? [sprintf('Worker %s updated successfully.', $field->label()), null]
            : [null, sprintf('There is no worker #%d.', $workerId)];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function processRestartWorker(AdminRequest $request): array
    {
        $workerId = $request->getPostPositiveInt('worker_id');

        if ($workerId === null) {
            return [null, 'Invalid worker selected for restart.'];
        }

        $result = $this->workerService->restartWorker($workerId);

        if ($result->isSuccessful()) {
            return [$this->appendCommandOutput(
                sprintf('Worker #%d restart signal sent successfully.', $workerId),
                $result
            ), null];
        }

        if ($result->getExitCode() === 1) {
            return [null, sprintf(
                'No running process matched worker #%d. It may already be stopped.',
                $workerId
            )];
        }

        return [null, $this->appendCommandOutput(
            sprintf('Unable to restart worker #%d (exit code %d).', $workerId, $result->getExitCode()),
            $result
        )];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function processRestartAllWorkers(): array
    {
        $result = $this->workerService->restartAllWorkers();

        if ($result->isSuccessful()) {
            return [$this->appendCommandOutput('All workers received the restart signal.', $result), null];
        }

        if ($result->getExitCode() === 1) {
            return [null, 'No worker processes matched the restart request. They may already be stopped.'];
        }

        return [null, $this->appendCommandOutput(
            sprintf('Unable to restart all workers (exit code %d).', $result->getExitCode()),
            $result
        )];
    }

    private function appendCommandOutput(string $message, CommandExecutionResult $result): string
    {
        $output = trim($result->getOutput());

        if ($output === '') {
            return $message;
        }

        return $message . ' ' . $output;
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
