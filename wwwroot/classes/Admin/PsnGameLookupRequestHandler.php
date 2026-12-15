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
            } catch (PsnGameLookupException $exception) {
                $errorMessage = $exception->getMessage();
            } catch (Throwable $exception) {
                $message = trim($exception->getMessage());

                if ($message === '') {
                    $message = 'An unexpected error occurred while looking up the game. Please try again later.';
                }

                $errorMessage = $message;
            }
        }

        return new PsnGameLookupRequestResult($normalizedGameId, $result, $errorMessage);
    }
}
