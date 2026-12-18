<?php

declare(strict_types=1);

namespace PSN100;

final readonly class GameLeaderboardRow
{
    public function __construct(
        private string $accountId,
        private string $avatarUrl,
        private string $countryCode,
        private string $onlineId,
        private int $trophyCountNpwr,
        private int $trophyCountSony,
        private int $bronzeCount,
        private int $silverCount,
        private int $goldCount,
        private int $platinumCount,
        private int $progress,
        private string $lastKnownDate,
        private ?string $firstTrophyDate = null,
        private ?string $lastTrophyDate = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromArray(array $row): self
    {
        return new self(
            accountId: (string) ($row['account_id'] ?? ''),
            avatarUrl: (string) ($row['avatar_url'] ?? ''),
            countryCode: (string) ($row['country'] ?? ''),
            onlineId: (string) ($row['name'] ?? ''),
            trophyCountNpwr: (int) ($row['trophy_count_npwr'] ?? 0),
            trophyCountSony: (int) ($row['trophy_count_sony'] ?? 0),
            bronzeCount: (int) ($row['bronze'] ?? 0),
            silverCount: (int) ($row['silver'] ?? 0),
            goldCount: (int) ($row['gold'] ?? 0),
            platinumCount: (int) ($row['platinum'] ?? 0),
            progress: (int) ($row['progress'] ?? 0),
            lastKnownDate: (string) ($row['last_known_date'] ?? ''),
            firstTrophyDate: self::readOptionalDate($row, 'first_trophy_date'),
            lastTrophyDate: self::readOptionalDate($row, 'last_trophy_date'),
        );
    }

    public function matchesAccountId(?string $accountId): bool
    {
        return $accountId !== null && $accountId !== '' && $this->accountId !== '' && $this->accountId === $accountId;
    }

    public function getAvatarUrl(): string
    {
        return $this->avatarUrl;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }

    public function getCountryName(Utility $utility): string
    {
        return $utility->getCountryName($this->countryCode);
    }

    public function getOnlineId(): string
    {
        return $this->onlineId;
    }

    public function getBronzeCount(): int
    {
        return $this->bronzeCount;
    }

    public function getSilverCount(): int
    {
        return $this->silverCount;
    }

    public function getGoldCount(): int
    {
        return $this->goldCount;
    }

    public function getPlatinumCount(): int
    {
        return $this->platinumCount;
    }

    public function getProgress(): int
    {
        return $this->progress;
    }

    public function getLastKnownDate(): string
    {
        return $this->lastKnownDate;
    }

    /**
     * Date of the player's last earned trophy in this game, or null when none is stored.
     */
    public function getLastTrophyDate(): ?string
    {
        return $this->lastTrophyDate;
    }

    /**
     * Time from the first to the last earned trophy, such as "2 days and 3 hours",
     * or null when either date is missing or invalid.
     */
    #[\NoDiscard]
    public function getCompletionTime(): ?string
    {
        if ($this->firstTrophyDate === null || $this->lastTrophyDate === null) {
            return null;
        }

        try {
            $start = new \DateTimeImmutable($this->firstTrophyDate);
            $end = new \DateTimeImmutable($this->lastTrophyDate);
        } catch (\DateMalformedStringException) {
            return null;
        }

        return DateDurationSummary::format($start, $end, locale: 'en') ?? '0 seconds';
    }

    public function hasHiddenTrophies(): bool
    {
        return $this->trophyCountNpwr < $this->trophyCountSony;
    }

    /**
     * @return array<string, string>
     */
    public function getAvatarQueryParameters(GamePlayerFilter $filter): array
    {
        return $filter->withAvatar($this->avatarUrl);
    }

    /**
     * @return array<string, string>
     */
    public function getCountryQueryParameters(GamePlayerFilter $filter): array
    {
        return $filter->withCountry($this->countryCode);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function readOptionalDate(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
