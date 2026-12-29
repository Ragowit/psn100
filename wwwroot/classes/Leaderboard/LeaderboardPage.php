<?php

declare(strict_types=1);

namespace PSN100\Leaderboard;

use PSN100\Paginator;
use PSN100\PlayerListFilter;
use PSN100\RequestParameter;

/**
 * The players that a request to a leaderboard shows.
 */
final readonly class LeaderboardPage
{
    private PlayerListFilter $filter;

    private Paginator $paginator;

    /**
     * @var list<LeaderboardRow>
     */
    private array $rows;

    private ?string $highlightedPlayer;

    /**
     * @param array<string, mixed> $queryParameters
     */
    public function __construct(Leaderboard $leaderboard, LeaderboardService $service, array $queryParameters)
    {
        $this->filter = PlayerListFilter::fromArray($queryParameters);
        $this->paginator = new Paginator(
            RequestParameter::toPage($queryParameters['page'] ?? null),
            $service->countPlayers($this->filter),
            LeaderboardService::PAGE_SIZE
        );
        $this->rows = $service->getRows($leaderboard, $this->filter, $this->paginator);

        $player = $queryParameters['player'] ?? null;
        $this->highlightedPlayer = is_string($player) ? trim($player) : null;
    }

    public function getFilter(): PlayerListFilter
    {
        return $this->filter;
    }

    public function getPaginator(): Paginator
    {
        return $this->paginator;
    }

    /**
     * @return list<LeaderboardRow>
     */
    public function getRows(): array
    {
        return $this->rows;
    }

    /**
     * Whether the link that led to the page was about this player.
     */
    public function isHighlighted(LeaderboardRow $row): bool
    {
        return $this->highlightedPlayer !== null && strcasecmp($row->player->onlineId, $this->highlightedPlayer) === 0;
    }
}
