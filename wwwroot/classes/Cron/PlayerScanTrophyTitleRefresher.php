<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PSN100\PlayStation\TrophyIconUrl;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;

/**
 * Asks once more for an entry in a player's list that Sony has filled with another game's data or left without a date.
 */
final readonly class PlayerScanTrophyTitleRefresher
{
    private const int DELAY_SECONDS = 2;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(private Psn100Logger $logger, private \Closure $sleeper)
    {
    }

    /**
     * @return UserTrophyTitle The entry to use. It can still be wrong. A lasting fault at Sony must not block the
     *     player's scan, and nothing about the title itself is taken from here.
     */
    public function refreshIfWrong(TrophyUser $user, UserTrophyTitle $title): UserTrophyTitle
    {
        $otherOwner = self::findOtherOwner($title);

        if ($otherOwner === null && $title->lastUpdatedDate() !== null) {
            return $title;
        }

        ($this->sleeper)(self::DELAY_SECONDS);
        $refreshedTitle = $this->fetchTitle($user, $title->npCommunicationId()) ?? $title;

        if ($otherOwner !== null && self::findOtherOwner($refreshedTitle) !== null) {
            $this->logger->log(sprintf(
                'The trophy list of %s had data from %s in the entry for %s. A new request returned the wrong data '
                . 'again. Response headers: %s',
                $user->onlineId(),
                $otherOwner,
                $title->npCommunicationId(),
                $title->describeResponse()
            ));
        }

        return $refreshedTitle;
    }

    private static function findOtherOwner(UserTrophyTitle $title): ?string
    {
        return TrophyIconUrl::findOtherOwner($title->iconUrl(), $title->npCommunicationId());
    }

    /**
     * Stops at the title, so the pages after it are not fetched.
     */
    private function fetchTitle(TrophyUser $user, string $npCommunicationId): ?UserTrophyTitle
    {
        foreach ($user->trophyTitles() as $title) {
            if ($title->npCommunicationId() === $npCommunicationId) {
                return $title;
            }
        }

        return null;
    }
}
