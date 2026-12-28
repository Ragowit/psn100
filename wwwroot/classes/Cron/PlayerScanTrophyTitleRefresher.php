<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\PlayStation\TrophyIconUrl;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;

/**
 * Validates and refreshes PSN trophy title payloads during player scans.
 *
 * Encapsulates PSN title icon and last-updated-date retry logic that was
 * previously embedded in ThirtyMinuteCronJob.
 */
final readonly class PlayerScanTrophyTitleRefresher
{
    private const \Closure DEFAULT_SLEEPER = sleep(...);

    public function __construct(
        private Psn100Logger $logger,
        private PlayerScanTitleMetadataHelper $titleMetadataHelper,
        private WorkerScanCoordinator $workerScanCoordinator,
        private \Closure $sleeper = self::DEFAULT_SLEEPER,
    ) {
    }

    /**
     * @param TrophyUser $user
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

            ($this->sleeper)(2);

            $trophyTitle = $this->refetchTrophyTitleByNpCommunicationId($user, $npCommunicationId, $trophyTitle);
        }

        return null;
    }

    /**
     * @param TrophyUser $user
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

            ($this->sleeper)(2);

            $trophyTitle = $this->refetchTrophyTitleByNpCommunicationId($user, $npCommunicationId, $trophyTitle);
        }

        return null;
    }

    /**
     * PSN sometimes fills a title's entry with another game's data. Asks once more in that case.
     *
     * The entry is used even if it is still wrong, so a lasting fault at Sony can't block the
     * player's scan: title metadata is only written from data that two workers agree on. The
     * last updated date can be wrong until the next scan.
     *
     * @param TrophyUser $user
     * @param UserTrophyTitle $trophyTitle
     * @return UserTrophyTitle
     */
    public function ensureOwnTitleData(object $user, object $trophyTitle, string $onlineId): object
    {
        $npCommunicationId = (string) $trophyTitle->npCommunicationId();
        $otherOwner = TrophyIconUrl::findOtherOwner((string) $trophyTitle->iconUrl(), $npCommunicationId);

        if ($otherOwner === null) {
            return $trophyTitle;
        }

        ($this->sleeper)(2);
        $refreshedTitle = $this->refetchTrophyTitleByNpCommunicationId($user, $npCommunicationId, $trophyTitle);

        if (TrophyIconUrl::findOtherOwner((string) $refreshedTitle->iconUrl(), $npCommunicationId) === null) {
            // Not logged: only the right data is used, so there is nothing to act on.
            return $refreshedTitle;
        }

        $this->logger->log(sprintf(
            'The trophy list of %s had data from %s in the entry for %s. A new request returned the wrong data again. '
            . 'Response headers: %s',
            $onlineId,
            $otherOwner,
            $npCommunicationId,
            $trophyTitle instanceof UserTrophyTitle ? $trophyTitle->describeResponse() : '',
        ));

        return $refreshedTitle;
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

        ($this->sleeper)(60);
    }

    /**
     * @param TrophyUser $user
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
