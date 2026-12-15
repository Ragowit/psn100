<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

final readonly class PlayerLogPageContext
{
    private PlayerNavigation $playerNavigation;

    private PlayerPlatformFilterOptions $platformFilterOptions;

    private TrophyRarityFormatter $trophyRarityFormatter;

    private string $title;

    /**
     * @param array<string, mixed> $playerData
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    public static function fromGlobals(
        PDO $database,
        array $playerData,
        int $accountId,
        array $queryParameters
    ): self {
        $filter = PlayerLogFilter::fromArray($queryParameters);
        $playerLogService = new PlayerLogService($database);
        $playerLogPage = new PlayerLogPage(
            $playerLogService,
            $filter,
            self::extractPlayerAccountId($playerData),
            self::extractPlayerStatus($playerData)
        );

        $playerSummaryService = new PlayerSummaryService($database);
        $playerSummary = $playerSummaryService->getSummary($accountId);

        return new self(
            $playerLogPage,
            $playerSummary,
            $filter,
            self::extractOnlineId($playerData),
            self::extractPlayerAccountId($playerData),
            self::extractPlayerStatus($playerData)
        );
    }

    #[\NoDiscard]
    public static function fromComponents(
        PlayerLogPage $playerLogPage,
        PlayerSummary $playerSummary,
        PlayerLogFilter $filter,
        string $playerOnlineId,
        int $playerAccountId,
        PlayerStatus $playerStatus
    ): self {
        return new self(
            $playerLogPage,
            $playerSummary,
            $filter,
            $playerOnlineId,
            $playerAccountId,
            $playerStatus
        );
    }

    private function __construct(
        private PlayerLogPage $playerLogPage,
        private PlayerSummary $playerSummary,
        private PlayerLogFilter $filter,
        private string $playerOnlineId,
        private int $playerAccountId,
        private PlayerStatus $playerStatus,
    ) {
        $this->playerNavigation = PlayerNavigation::forSection($playerOnlineId, PlayerNavigationSection::LOG);
        $this->platformFilterOptions = PlayerPlatformFilterOptions::fromSelectionCallback(
            fn (string $platform): bool => $this->filter->isPlatformSelected($platform)
        );
        $this->trophyRarityFormatter = new TrophyRarityFormatter();
        $this->title = sprintf("%s's Trophy Log ~ PSN 100%%", $playerOnlineId);
    }

    public function getPlayerLogPage(): PlayerLogPage
    {
        return $this->playerLogPage;
    }

    public function getPlayerSummary(): PlayerSummary
    {
        return $this->playerSummary;
    }

    public function getFilter(): PlayerLogFilter
    {
        return $this->filter;
    }

    public function getPlayerNavigation(): PlayerNavigation
    {
        return $this->playerNavigation;
    }

    public function getPlatformFilterOptions(): PlayerPlatformFilterOptions
    {
        return $this->platformFilterOptions;
    }

    public function getTrophyRarityFormatter(): TrophyRarityFormatter
    {
        return $this->trophyRarityFormatter;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getPlayerOnlineId(): string
    {
        return $this->playerOnlineId;
    }

    public function getPlayerAccountId(): int
    {
        return $this->playerAccountId;
    }

    public function isPlayerFlagged(): bool
    {
        return $this->playerStatus->isFlagged();
    }

    public function isPlayerPrivate(): bool
    {
        return $this->playerStatus->isPrivateProfile();
    }

    public function shouldDisplayLog(): bool
    {
        return !$this->isPlayerFlagged() && !$this->isPlayerPrivate();
    }

    /**
     * @return PlayerLogEntry[]
     */
    public function getTrophies(): array
    {
        return $this->playerLogPage->getTrophies();
    }

    /**
     * @param array<string, mixed> $playerData
     */
    private static function extractOnlineId(array $playerData): string
    {
        return (string) ($playerData['online_id'] ?? '');
    }

    /**
     * @param array<string, mixed> $playerData
     */
    private static function extractPlayerAccountId(array $playerData): int
    {
        return (int) ($playerData['account_id'] ?? 0);
    }

    /**
     * @param array<string, mixed> $playerData
     */
    private static function extractPlayerStatus(array $playerData): PlayerStatus
    {
        return PlayerStatus::fromValue((int) ($playerData['status'] ?? PlayerStatus::NORMAL->value));
    }
}
