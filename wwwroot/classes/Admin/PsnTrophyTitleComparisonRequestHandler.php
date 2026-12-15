<?php

declare(strict_types=1);

namespace PSN100\Admin;

use Throwable;

final readonly class PsnTrophyTitleComparisonRequestHandler
{
    #[\NoDiscard]
    public static function handle(
        PsnTrophyTitleComparisonService $service,
        string $accountId,
        string $source
    ): PsnTrophyTitleComparisonRequestResult {
        $normalizedAccountId = trim($accountId);
        $normalizedSource = PsnTrophyTitleComparisonService::normalizeSource($source)
            ?? PsnTrophyTitleComparisonSource::Direct;
        $result = null;
        $errorMessage = null;

        if ($normalizedAccountId !== '') {
            try {
                $result = $service->compareByAccountId($normalizedAccountId, $normalizedSource);
            } catch (PsnTrophyTitleComparisonException $exception) {
                $errorMessage = $exception->getMessage();
            } catch (Throwable $exception) {
                $message = trim($exception->getMessage());
                if ($message === '') {
                    $message = 'An unexpected error occurred while comparing trophy title lookups. Please try again '
                        . 'later.';
                }

                $errorMessage = $message;
            }
        }

        return new PsnTrophyTitleComparisonRequestResult(
            $normalizedAccountId,
            $normalizedSource->value,
            $result,
            $errorMessage
        );
    }
}
