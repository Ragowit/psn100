<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\Psn100Logger;
use Tustin\PlayStation\Model\Trophy\UserTrophyTitle;
use Tustin\PlayStation\Model\User;

/**
 * Validates and refreshes PSN trophy title payloads during player scans.
 *
 * Encapsulates PSN title icon and last-updated-date retry logic that was
 * previously embedded in ThirtyMinuteCronJob.
 */
final readonly class PlayerScanTrophyTitleRefresher
{
    public function __construct(
        private Psn100Logger $logger,
        private PlayerScanTitleMetadataHelper $titleMetadataHelper,
        private WorkerScanCoordinator $workerScanCoordinator,
    ) {
    }

    /**
     * @param User $user
     * @param UserTrophyTitle $trophyTitle
     * @return UserTrophyTitle|null
     */
    public function ensureTrophyTitleIcon(
        object $user,
        object $trophyTitle,
        string $onlineId
    ): ?object {
        $maxAttempts = 2;
        $npCommunicationId = (string) $trophyTitle->npCommunicationId();

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $iconUrl = ((string) $trophyTitle->iconUrl()) |> trim(...);

            if ($iconUrl !== '') {
                return $trophyTitle;
            }

            if ($attempt === $maxAttempts) {
                $titleName = ((string) $trophyTitle->name()) |> trim(...);
                $titleNameForLog = $titleName === '' ? $npCommunicationId : $titleName;

                $this->logger->log(sprintf(
                    'Trophy title "%s" (%s) is missing an icon while processing user %s (attempt %d/%d).',
                    $titleNameForLog,
                    $npCommunicationId,
                    $onlineId,
                    $attempt,
                    $maxAttempts
                ));

                break;
            }

            sleep(2);

            $trophyTitle = $this->refetchTrophyTitleByNpCommunicationId($user, $npCommunicationId, $trophyTitle);
        }

        return null;
    }

    /**
     * @param User $user
     * @param UserTrophyTitle $trophyTitle
     * @return UserTrophyTitle|null
     */
    public function ensureValidTrophyTitleLastUpdatedDate(
        object $user,
        object $trophyTitle,
        string $onlineId
    ): ?object {
        $maxAttempts = 2;
        $npCommunicationId = (string) $trophyTitle->npCommunicationId();

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            if ($this->titleMetadataHelper->isValidSonyLastUpdatedDateTime($trophyTitle->lastUpdatedDateTime())) {
                return $trophyTitle;
            }

            if ($attempt === $maxAttempts) {
                $titleName = ((string) $trophyTitle->name()) |> trim(...);
                $titleNameForLog = $titleName === '' ? $npCommunicationId : $titleName;

                $this->logger->log(sprintf(
                    'Trophy title "%s" (%s) has an invalid last updated date while processing user %s (attempt %d/%d).',
                    $titleNameForLog,
                    $npCommunicationId,
                    $onlineId,
                    $attempt,
                    $maxAttempts
                ));

                break;
            }

            sleep(2);

            $trophyTitle = $this->refetchTrophyTitleByNpCommunicationId($user, $npCommunicationId, $trophyTitle);
        }

        return null;
    }

    public function pauseBeforeRetryingInvalidApiResponse(int $workerId, string $onlineId): void
    {
        $this->workerScanCoordinator->setWaitingScanProgress(
            $workerId,
            sprintf(
                'Encountered an invalid response from the PlayStation API while scanning %s. Waiting 1 minute before '
                . 'retrying.',
                $onlineId
            )
        );

        sleep(60);
    }

    /**
     * @param User $user
     * @param UserTrophyTitle $fallbackTitle
     * @return UserTrophyTitle
     */
    private function refetchTrophyTitleByNpCommunicationId(
        object $user,
        string $npCommunicationId,
        object $fallbackTitle
    ): object {
        // Keep this lazy: trophyTitles() may be a paginated collection, so avoid
        // iterator_to_array()/array_find() which would fetch every page first.
        foreach ($user->trophyTitles() as $refreshedTitle) {
            if ((string) $refreshedTitle->npCommunicationId() === $npCommunicationId) {
                return $refreshedTitle;
            }
        }

        return $fallbackTitle;
    }
}
