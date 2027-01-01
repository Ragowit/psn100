<?php

declare(strict_types=1);

namespace PSN100\Admin;

use RuntimeException;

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
        $notice = $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => AdminNotice::success($this->handleAction($request)))
            : null;

        return new PlayerQueueAdminPageResult(
            $this->service->getEntries($this->entryLimit),
            $this->service->getSummary(),
            $notice
        );
    }

    private function handleAction(AdminRequest $request): string
    {
        return match (PlayerQueueAdminAction::tryFrom($request->getPostString('action'))) {
            PlayerQueueAdminAction::RemoveEntry => $this->removeEntry($request->getPostString('online_id')),
            PlayerQueueAdminAction::RemoveIpAddress => $this->removeIpAddress($request->getPostString('ip_address')),
            null => throw new RuntimeException('Unknown action.'),
        };
    }

    private function removeEntry(string $onlineId): string
    {
        if ($onlineId === '' || mb_strlen($onlineId) > self::MAX_ONLINE_ID_LENGTH) {
            throw new RuntimeException('Please provide a valid PSN name to remove.');
        }

        if (!$this->service->removeEntry($onlineId)) {
            throw new RuntimeException(sprintf('%s is no longer in the queue.', $onlineId));
        }

        return sprintf('Removed %s from the queue.', $onlineId);
    }

    private function removeIpAddress(string $ipAddress): string
    {
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
            throw new RuntimeException('Please provide a valid IP address to remove.');
        }

        $removed = $this->service->removeEntriesByIpAddress($ipAddress);

        if ($removed === 0) {
            throw new RuntimeException(sprintf('No queue entries were found for %s.', $ipAddress));
        }

        return sprintf('Removed %d %s from %s.', $removed, $removed === 1 ? 'entry' : 'entries', $ipAddress);
    }
}
