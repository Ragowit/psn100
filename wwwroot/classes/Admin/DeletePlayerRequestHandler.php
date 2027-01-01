<?php

declare(strict_types=1);

namespace PSN100\Admin;

use RuntimeException;

/**
 * Deletes a player for the page that asks for it. The admin has to confirm which player it is first.
 */
final readonly class DeletePlayerRequestHandler
{
    public function __construct(private DeletePlayerService $service)
    {
    }

    /**
     * @return DeletePlayerConfirmation|AdminNotice|null the player to confirm, or how it went
     */
    public function handle(AdminRequest $request): DeletePlayerConfirmation|AdminNotice|null
    {
        if (!$request->isPost()) {
            return null;
        }

        try {
            $player = $this->findPlayer($request->getPostString('account_id'), $request->getPostString('online_id'));

            return $request->getPostString('confirm_delete') === '1'
                ? $this->deletePlayer($player->accountId, $request->getPostString('opt_out') === '1')
                : $player;
        } catch (\Throwable $exception) {
            return AdminNotice::error($exception);
        }
    }

    private function findPlayer(string $accountId, string $onlineId): DeletePlayerConfirmation
    {
        if ($accountId === '' && $onlineId === '') {
            throw new RuntimeException('Please provide an account ID or an online ID.');
        }

        if ($accountId === '') {
            $player = $this->service->findPlayerByOnlineId($onlineId)
                ?? throw new RuntimeException('No player was found with that online ID.');
        } elseif (!ctype_digit($accountId)) {
            throw new RuntimeException('Please provide a numeric account ID.');
        } else {
            $player = $this->service->findPlayerByAccountId($accountId)
                ?? throw new RuntimeException('No player was found with that account ID.');
        }

        return new DeletePlayerConfirmation($player['account_id'], $player['online_id']);
    }

    private function deletePlayer(string $accountId, bool $optOut): AdminNotice
    {
        $counts = $this->service->deletePlayerByAccountId($accountId, $optOut);

        return AdminNotice::success(
            "Deleted data for account ID {$accountId}."
                . ($optOut ? " The player is opted out and won't be added again." : ''),
            array_map(
                static fn (string $table, int $count): string => "{$table}: {$count} rows deleted",
                array_keys($counts),
                $counts
            )
        );
    }
}
