<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class WorkerCredentialRevealHandler
{
    public function __construct(private WorkerService $workerService)
    {
    }

    public function handle(AdminRequest $request): WorkerCredentialRevealResult
    {
        if (!$request->isPost()) {
            return WorkerCredentialRevealResult::error('Invalid request method.');
        }

        $workerId = $request->getPostPositiveInt('worker_id');
        $credentialField = WorkerCredentialField::fromMixed($request->getPostString('credential'));

        if ($workerId === null || $credentialField === null) {
            return WorkerCredentialRevealResult::error('Invalid worker credential request.');
        }

        $credential = $this->workerService->fetchWorkerCredential($workerId, $credentialField);

        if ($credential === null) {
            return WorkerCredentialRevealResult::error('Worker not found.');
        }

        return WorkerCredentialRevealResult::success($credential);
    }
}
