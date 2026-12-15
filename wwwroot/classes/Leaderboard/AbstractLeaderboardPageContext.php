<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PDO;
use PlayerLeaderboardDataProvider;
use PlayerLeaderboardFilter;
use PlayerLeaderboardPage;
use Utility;

require_once __DIR__ . '/../PlayerLeaderboardFilter.php';
require_once __DIR__ . '/../PlayerLeaderboardPage.php';
require_once __DIR__ . '/../PlayerLeaderboardDataProvider.php';
require_once __DIR__ . '/../Utility.php';

abstract class AbstractLeaderboardPageContext
{
    /**
     * @var array<string, string>
     */
    private array $filterParameters;

    /**
     * @var array<string, string>
     */
    private array $currentPageParameters;

    private ?string $highlightedPlayerId;

    /**
     * @var AbstractLeaderboardRow[]
     */
    private array $rows;

    /**
     * @param array<string, mixed> $queryParameters
     */
    final protected function __construct(
        private readonly PlayerLeaderboardPage $leaderboardPage,
        private readonly PlayerLeaderboardFilter $filter,
        private readonly Utility $utility,
        array $queryParameters,
    ) {
        $this->filterParameters = $leaderboardPage->getFilterParameters();
        $this->currentPageParameters = $leaderboardPage->getPageQueryParameters($leaderboardPage->getCurrentPage());
        $this->highlightedPlayerId = $this->resolveHighlightedPlayerId($queryParameters);
        $this->rows = $this->buildRows();
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    #[\NoDiscard]
    final public static function fromGlobals(PDO $database, Utility $utility, array $queryParameters): static
    {
        $dataProvider = static::createDataProvider($database);
        $playerLeaderboardFilter = PlayerLeaderboardFilter::fromArray($queryParameters);
        $playerLeaderboardPage = new PlayerLeaderboardPage($dataProvider, $playerLeaderboardFilter);

        return new static($playerLeaderboardPage, $playerLeaderboardFilter, $utility, $queryParameters);
    }

    abstract public function getTitle(): string;

    /**
     * @return AbstractLeaderboardRow[]
     */
    final public function getRows(): array
    {
        return $this->rows;
    }

    /**
     * @return array<string, string>
     */
    final public function getFilterQueryParameters(): array
    {
        return $this->filterParameters;
    }

    /**
     * @return array<string, string>
     */
    final public function getCurrentPageQueryParameters(): array
    {
        return $this->currentPageParameters;
    }

    final public function shouldShowCountryRank(): bool
    {
        return $this->filter->hasCountry();
    }

    final public function getLeaderboardPage(): PlayerLeaderboardPage
    {
        return $this->leaderboardPage;
    }

    abstract protected static function createDataProvider(PDO $database): PlayerLeaderboardDataProvider;

    /**
     * @param array<string, mixed> $player
     * @param array<string, string> $filterParameters
     */
    abstract protected function createRow(
        array $player,
        PlayerLeaderboardFilter $filter,
        Utility $utility,
        ?string $highlightedPlayerId,
        array $filterParameters
    ): AbstractLeaderboardRow;

    /**
     * @return AbstractLeaderboardRow[]
     */
    private function buildRows(): array
    {
        $players = $this->leaderboardPage->getPlayers();

        return array_map(
            fn (array $player): AbstractLeaderboardRow => $this->createRow(
                $player,
                $this->filter,
                $this->utility,
                $this->highlightedPlayerId,
                $this->filterParameters
            ),
            $players
        );
    }

    /**
     * @param array<string, mixed> $queryParameters
     */
    private function resolveHighlightedPlayerId(array $queryParameters): ?string
    {
        $highlightedPlayer = $queryParameters['player'] ?? null;

        if ($highlightedPlayer === null) {
            return null;
        }

        $highlightedPlayer = ((string) $highlightedPlayer) |> trim(...);

        return $highlightedPlayer !== '' ? $highlightedPlayer : null;
    }
}
