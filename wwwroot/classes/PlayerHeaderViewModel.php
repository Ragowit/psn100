<?php

declare(strict_types=1);

namespace PSN100;

use PSN100\Leaderboard\Leaderboard;
use PSN100\Leaderboard\PlayerRank;

final readonly class PlayerHeaderViewModel
{
    /**
     * @param array<string, mixed> $player
     */
    public function __construct(
        private array $player,
        private PlayerSummary $playerSummary,
        private Utility $utility
    ) {
    }

    public function getAboutMe(): string
    {
        $aboutMe = (string) ($this->player['about_me'] ?? '');

        $escapedAboutMe = Html::escape($aboutMe);

        return str_replace(["\r\n", "\r", "\n"], '&#10;', $escapedAboutMe);
    }

    public function getCountryName(): string
    {
        return $this->utility->getCountryName($this->player['country'] ?? null);
    }

    public function getTotalTrophies(): int
    {
        return (int) ($this->player['bronze'] ?? 0)
            + (int) ($this->player['silver'] ?? 0)
            + (int) ($this->player['gold'] ?? 0)
            + (int) ($this->player['platinum'] ?? 0);
    }

    public function getNumberOfGames(): int
    {
        return $this->playerSummary->getNumberOfGames();
    }

    public function getNumberOfCompletedGames(): int
    {
        return $this->playerSummary->getNumberOfCompletedGames();
    }

    public function getAverageProgress(): ?float
    {
        $averageProgress = $this->playerSummary->getAverageProgress();

        return $averageProgress !== null ? (float) $averageProgress : null;
    }

    public function getUnearnedTrophies(): int
    {
        return $this->playerSummary->getUnearnedTrophies();
    }

    public function canShowPlayerStats(): bool
    {
        return !$this->getStatus()->isRestricted();
    }

    /**
     * @return string[]
     */
    public function getAlerts(): array
    {
        $status = $this->getStatus();
        $onlineId = $this->getOnlineId();
        $accountId = $this->getAccountId();

        $alerts = match ($status) {
            PlayerStatus::FLAGGED => [
                PlayerStatusNotice::flagged($onlineId, (string) $accountId)->getMessage(),
            ],
            PlayerStatus::PRIVATE_PROFILE => [
                PlayerStatusNotice::privateProfile()->getMessage()
                . ' Make sure this player is no longer private, and then issue a new scan of the profile on the front '
                . 'page. Players who stay private for three months are removed from this site.',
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
            PlayerStatus::NORMAL => [],
        };

        if ($status->isRestricted() || $status === PlayerStatus::NEW_PLAYER) {
            return $alerts;
        }

        if ($this->hasHiddenTrophies()) {
            $alerts[] = sprintf(
                'This player has <a '
                . 'href="https://www.playstation.com/en-us/support/games/hide-games-playstation-library/">hidden %s '
                . 'of their trophies</a>.',
                number_format($this->getHiddenTrophyCount())
            );
        }

        if ($status === PlayerStatus::INACTIVE) {
            return $alerts;
        }

        if ($this->isUnranked()) {
            $alerts[] = "This player isn't ranked within the top 10000 and will not have their trophies contributed to "
                . "the site statistics.";
        }

        return $alerts;
    }

    /**
     * @return PlayerRank|null null when the leaderboard does not list the player
     */
    public function getWorldRank(Leaderboard $leaderboard): ?PlayerRank
    {
        return $this->getRank($leaderboard, null);
    }

    /**
     * @return PlayerRank|null null when the leaderboard does not list the player
     */
    public function getCountryRank(Leaderboard $leaderboard): ?PlayerRank
    {
        return $this->getRank($leaderboard, $this->getCountryCode());
    }

    public function hasLastUpdatedDate(): bool
    {
        $lastUpdated = $this->player['last_updated_date'] ?? null;

        return is_string($lastUpdated) && $lastUpdated !== '';
    }

    public function getLastUpdatedDate(): ?string
    {
        if (!$this->hasLastUpdatedDate()) {
            return null;
        }

        return (string) $this->player['last_updated_date'];
    }

    public function getCountryCode(): string
    {
        return (string) ($this->player['country'] ?? '');
    }

    public function getOnlineId(): string
    {
        return (string) ($this->player['online_id'] ?? '');
    }

    private function getAccountId(): int
    {
        return (int) ($this->player['account_id'] ?? 0);
    }

    private function getStatus(): PlayerStatus
    {
        return PlayerStatus::fromValue((int) ($this->player['status'] ?? PlayerStatus::NORMAL->value));
    }

    private function hasHiddenTrophies(): bool
    {
        if ($this->getStatus()->isPrivateProfile()) {
            return false;
        }

        return $this->getHiddenTrophyCount() > 0;
    }

    private function getHiddenTrophyCount(): int
    {
        $sonyCount = (int) ($this->player['trophy_count_sony'] ?? 0);
        $npwrCount = (int) ($this->player['trophy_count_npwr'] ?? 0);

        return max(0, $sonyCount - $npwrCount);
    }

    private function isUnranked(): bool
    {
        $ranking = (int) ($this->player['ranking'] ?? 0);

        return $ranking === 0 || $ranking > 10000;
    }

    private function getRank(Leaderboard $leaderboard, ?string $country): ?PlayerRank
    {
        $rank = (int) ($this->player[$leaderboard->getRankColumn($country !== null)] ?? 0);

        if ($rank === 0 || $this->getStatus() !== PlayerStatus::NORMAL) {
            return null;
        }

        return new PlayerRank(
            $leaderboard,
            $this->getOnlineId(),
            $country,
            $rank,
            (int) $this->player[$leaderboard->getLastWeekColumn($country !== null)]
        );
    }
}
