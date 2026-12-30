<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Throwable;

final readonly class PsnGameLookupRequestHandler
{
    #[\NoDiscard]
    public static function handle(PsnGameLookupService $lookupService, string $gameId): PsnGameLookupRequestResult
    {
        $normalizedGameId = trim($gameId);
        $result = null;
        $errorMessage = null;

        if ($normalizedGameId !== '') {
            try {
                $result = $lookupService->lookupByGameId($normalizedGameId);
            } catch (Throwable $exception) {
                $errorMessage = trim($exception->getMessage());

                if ($errorMessage === '') {
                    $errorMessage = 'An unexpected error occurred while looking up the game. Please try again later.';
                }
            }
        }

        return new PsnGameLookupRequestResult($normalizedGameId, $result, $errorMessage);
    }
}
