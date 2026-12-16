<?php

declare(strict_types=1);

namespace PSN100\Admin;

final readonly class PlayerQueueAdminPage
{
    private const int MAX_ONLINE_ID_LENGTH = 16;

    public function __construct(
        private PlayerQueueAdminService $service,
        private int $entryLimit = PlayerQueueAdminService::DEFAULT_ENTRY_LIMIT,
    ) {
    }

    public function handle(AdminRequest $request): PlayerQueueAdminPageResult
    {
        $successMessage = null;
        $errorMessage = null;

        if ($request->isPost()) {
            [$successMessage, $errorMessage] = $this->handleAction($request);
        }

        return new PlayerQueueAdminPageResult(
            $this->service->getEntries($this->entryLimit),
            $this->service->getSummary(),
            $successMessage,
            $errorMessage,
        );
    }

    /**
     * @return array{0: ?string, 1: ?string} Success message and error message.
     */
    private function handleAction(AdminRequest $request): array
    {
        $action = PlayerQueueAdminAction::tryFrom($request->getPostString('action'));

        return match ($action) {
            PlayerQueueAdminAction::RemoveEntry => $this->removeEntry($request->getPostString('online_id')),
            PlayerQueueAdminAction::RemoveIpAddress => $this->removeIpAddress($request->getPostString('ip_address')),
            null => [null, 'Unknown action.'],
        };
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function removeEntry(string $onlineId): array
    {
        if ($onlineId === '' || mb_strlen($onlineId) > self::MAX_ONLINE_ID_LENGTH) {
            return [null, 'Please provide a valid PSN name to remove.'];
        }

        if (!$this->service->removeEntry($onlineId)) {
            return [null, sprintf('%s is no longer in the queue.', $onlineId)];
        }

        return [sprintf('Removed %s from the queue.', $onlineId), null];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function removeIpAddress(string $ipAddress): array
    {
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            return [null, 'Please provide a valid IP address to remove.'];
        }

        $removed = $this->service->removeEntriesByIpAddress($ipAddress);

        if ($removed === 0) {
            return [null, sprintf('No queue entries were found for %s.', $ipAddress)];
        }

        return [
            sprintf('Removed %d %s from %s.', $removed, $removed === 1 ? 'entry' : 'entries', $ipAddress),
            null,
        ];
    }
}
