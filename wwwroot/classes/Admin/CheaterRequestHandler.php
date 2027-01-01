<?php

declare(strict_types=1);

namespace PSN100\Admin;

/**
 * Flags a player as a cheater for the page that asks for it.
 */
final readonly class CheaterRequestHandler
{
    public function __construct(private CheaterService $cheaterService)
    {
    }

    public function handle(AdminRequest $request): ?AdminNotice
    {
        return $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => $this->flagPlayer($request->getPostString('player')))
            : null;
    }

    private function flagPlayer(string $onlineId): AdminNotice
    {
        $this->cheaterService->markPlayerAsCheater($onlineId);

        return AdminNotice::success(sprintf('Player %s is now tagged as a cheater.', $onlineId));
    }
}
