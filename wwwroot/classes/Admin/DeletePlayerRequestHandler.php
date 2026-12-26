<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Html;
use Throwable;

final readonly class DeletePlayerRequestHandler
{
    public function __construct(private DeletePlayerService $service)
    {
    }

    public function handleRequest(AdminRequest $request): DeletePlayerRequestResult
    {
        if (!$request->isPost()) {
            return DeletePlayerRequestResult::empty();
        }

        $isConfirmed = $request->getPostString('confirm_delete') === '1';
        $isOptOut = $request->getPostString('opt_out') === '1';
        $accountIdInput = $request->getPostString('account_id');
        $onlineId = $request->getPostString('online_id');

        if ($accountIdInput === '' && $onlineId === '') {
            return DeletePlayerRequestResult::error('<p>Please provide an account ID or an online ID.</p>');
        }

        $player = null;

        if ($accountIdInput !== '') {
            if (!$this->isValidAccountId($accountIdInput)) {
                return DeletePlayerRequestResult::error('<p>Please provide a numeric account ID.</p>');
            }

            $player = $this->service->findPlayerByAccountId($accountIdInput);

            if ($player === null) {
                return DeletePlayerRequestResult::error('<p>No player was found with that account ID.</p>');
            }
        } else {
            $player = $this->service->findPlayerByOnlineId($onlineId);

            if ($player === null) {
                return DeletePlayerRequestResult::error('<p>No player was found with that online ID.</p>');
            }
        }

        $accountId = $player['account_id'];
        $resolvedOnlineId = $player['online_id'];

        if (!$isConfirmed) {
            return DeletePlayerRequestResult::confirmation(new DeletePlayerConfirmation($accountId, $resolvedOnlineId));
        }

        try {
            $counts = $this->service->deletePlayerByAccountId($accountId, $isOptOut);
        } catch (Throwable $exception) {
            return DeletePlayerRequestResult::error('<p>Failed to delete player data. Please try again.</p>');
        }

        $escapedAccountId = $this->escape($accountId);
        $items = '';

        foreach ($counts as $table => $count) {
            $items .= sprintf('<li>%s: %d rows deleted</li>', $this->escape((string) $table), $count);
        }

        $message = sprintf(
            '<p>Deleted data for account ID %s.%s</p><ul>%s</ul>',
            $escapedAccountId,
            $isOptOut ? ' The player is opted out and won\'t be added again.' : '',
            $items
        );

        return DeletePlayerRequestResult::success($message);
    }

    private function isValidAccountId(string $accountId): bool
    {
        return $accountId !== '' && preg_match('/^\\d+$/', $accountId) === 1;
    }

    private function escape(string $value): string
    {
        return Html::escape($value);
    }
}
