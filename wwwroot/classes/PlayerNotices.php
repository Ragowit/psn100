<?php

declare(strict_types=1);

namespace PSN100;

/**
 * What the pages of a player tell about the player's status, as HTML.
 */
final readonly class PlayerNotices
{
    private const string ISSUES_URL = 'https://github.com/Ragowit/psn100/issues';

    private const string PRIVATE_PROFILE = 'This player seems to have a <a class="link-underline '
        . 'link-underline-opacity-0 link-underline-opacity-100-hover" '
        . 'href="https://www.playstation.com/en-us/support/account/privacy-settings-psn/">private</a> profile.';

    private const string HIDDEN_TROPHIES = 'This player has <a '
        . 'href="https://www.playstation.com/en-us/support/games/hide-games-playstation-library/">hidden %s '
        . 'of their trophies</a>.';

    /** The lowest rank of the players whose trophies the site statistics count. */
    private const int LOWEST_COUNTED_RANK = 10000;

    /**
     * Why the pages don't show the player's trophies. Null when they do.
     */
    #[\NoDiscard]
    public static function getRestriction(Player $player): ?string
    {
        return match ($player->status) {
            PlayerStatus::FLAGGED => self::renderFlagged($player),
            PlayerStatus::PRIVATE_PROFILE => self::PRIVATE_PROFILE,
            default => null,
        };
    }

    /**
     * What every page of the player starts with.
     *
     * @return list<string>
     */
    #[\NoDiscard]
    public static function getAlerts(Player $player): array
    {
        $status = $player->status;
        $alerts = match ($status) {
            PlayerStatus::NORMAL => [],
            PlayerStatus::FLAGGED => [self::renderFlagged($player)],
            PlayerStatus::PRIVATE_PROFILE => [
                self::PRIVATE_PROFILE . ' Make sure this player is no longer private, and then issue a new scan of the '
                . 'profile on the front page. Players who stay private for three months are removed from this site.',
            ],
            PlayerStatus::INACTIVE => [
                'This player has not played a game in over a year and is considered inactive by this site. All data '
                . 'from this player will be excluded from site statistics and leaderboards.',
            ],
            PlayerStatus::UNAVAILABLE => [
                "This player's account no longer seems to exist at Sony. We check it daily, and remove the player from "
                . 'this site when the account has been missing for three months.',
            ],
            PlayerStatus::NEW_PLAYER => [
                'This is a new player currently being scanned for the first time. Rank and stats will be done once the '
                . 'scan is complete.',
            ],
        };

        if ($status->isRestricted() || $status === PlayerStatus::NEW_PLAYER) {
            return $alerts;
        }

        if ($player->hiddenTrophies > 0) {
            $alerts[] = sprintf(self::HIDDEN_TROPHIES, number_format($player->hiddenTrophies));
        }

        $isCounted = $player->rank > 0 && $player->rank <= self::LOWEST_COUNTED_RANK;

        if (!$isCounted && $status !== PlayerStatus::INACTIVE) {
            $alerts[] = "This player isn't ranked within the top 10000 and will not have their trophies contributed to "
                . 'the site statistics.';
        }

        return $alerts;
    }

    /**
     * The issues about a player who is flagged as a cheater, where the player can dispute it.
     */
    #[\NoDiscard]
    public static function getDisputeUrl(string $onlineId, ?string $accountId): string
    {
        $search = 'label:cheater ' . $onlineId;

        if ($accountId !== null && $accountId !== '') {
            $search .= ' OR ' . $accountId;
        }

        return self::ISSUES_URL . '?' . http_build_query(['q' => $search], encoding_type: PHP_QUERY_RFC3986);
    }

    private static function renderFlagged(Player $player): string
    {
        return sprintf(
            'This player has some funny looking trophy data. All data from this player will be excluded from site '
                . 'statistics and leaderboards. <a href="%s">Dispute</a>?',
            Html::escape(self::getDisputeUrl($player->onlineId, (string) $player->accountId))
        );
    }
}
