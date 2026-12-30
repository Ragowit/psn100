<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Rescans a game for the page that asks for it.
 */
final readonly class GameRescanRequestHandler
{
    public function __construct(private GameRescanService $service)
    {
    }

    public function handle(AdminRequest $request, AdminTaskStream $stream): AdminTaskResult
    {
        $gameId = $request->requirePostId('game', 'Game ID');
        $changes = $this->service->rescan($gameId, $stream->progress(...));

        return new AdminTaskResult(sprintf('Game %d is rescanned.', $gameId), changes: $changes);
    }
}
