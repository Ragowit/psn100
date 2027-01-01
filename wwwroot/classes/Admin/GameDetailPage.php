<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\ChangelogEntryType;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\RequestParameter;
use RuntimeException;

/**
 * Shows the details of a game, and does what the forms there ask for.
 */
final readonly class GameDetailPage
{
    public function __construct(private GameDetailService $games, private IgdbLinkManager $igdbLinks)
    {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        return new self(new GameDetailService($database), IgdbLinkManager::create($database));
    }

    /**
     * @param array<string, mixed> $query
     */
    public function handle(AdminRequest $request, array $query): GameDetailPageResult
    {
        [$game, $notice] = match (true) {
            !$request->isPost() => $this->findGame($query),
            $request->getPostString('task') === 'link' => $this->saveIgdbLink($request),
            default => $this->saveGame($request),
        };

        return new GameDetailPageResult(
            $game,
            $game === null ? null : $this->igdbLinks->findLink($game->npCommunicationId),
            $notice
        );
    }

    /**
     * @param array<string, mixed> $query
     * @return array{?GameDetail, ?AdminNotice}
     */
    private function findGame(array $query): array
    {
        $gameId = RequestParameter::toPositiveInt($query['game'] ?? null);
        $npCommunicationId = RequestParameter::toText($query['np_communication_id'] ?? null);

        if ($gameId === null && $npCommunicationId === '') {
            return [null, null];
        }

        $game = $gameId === null
            ? $this->games->findByNpCommunicationId($npCommunicationId)
            : $this->games->find($gameId);

        return [$game, $game === null ? AdminNotice::error(self::unknownGame()) : null];
    }

    /**
     * @return array{?GameDetail, AdminNotice}
     */
    private function saveGame(AdminRequest $request): array
    {
        $gameId = $request->getPostPositiveInt('game') ?? 0;
        $game = $this->games->find($gameId)?->withForm($request);
        $notice = AdminNotice::of(fn (): AdminNotice => AdminNotice::success(
            $this->describeChange($game ?? throw self::unknownGame())
        ));

        // What the admin has written stays in the form when it couldn't be saved.
        return [$notice->isError ? $game : $this->games->find($gameId), $notice];
    }

    private function describeChange(GameDetail $game): string
    {
        return match ($this->games->save($game)) {
            null => 'There was nothing to change.',
            ChangelogEntryType::GAME_UPDATE => sprintf('Game %d is saved.', $game->id),
            default => sprintf(
                'Game %d is saved, and %s now. The totals of its players follow when they are scanned the next time.',
                $game->id,
                $game->status->statusText()
            ),
        };
    }

    /**
     * @return array{?GameDetail, AdminNotice}
     */
    private function saveIgdbLink(AdminRequest $request): array
    {
        $game = $this->games->find($request->getPostPositiveInt('game') ?? 0);

        return [$game, AdminNotice::of(function () use ($request, $game): AdminNotice {
            $game ??= throw self::unknownGame();

            if ($request->getPostString('igdb_id') === '') {
                $this->igdbLinks->unlink($game->npCommunicationId);

                return AdminNotice::success(sprintf('The IGDB link of game %d is removed.', $game->id));
            }

            $igdbId = $request->requirePostId('igdb_id', 'IGDB ID');
            $link = $this->igdbLinks->findLink($game->npCommunicationId);

            if ($link?->igdbGameId === $igdbId && $link->source === IgdbLinkSource::Admin) {
                return AdminNotice::success('There was nothing to change.');
            }

            $this->igdbLinks->link($game->npCommunicationId, $igdbId, IgdbLinkSource::Admin);

            return AdminNotice::success(sprintf(
                'Game %d is linked to IGDB ID %d. The IGDB data appears on the game page after the next IGDB sync.',
                $game->id,
                $igdbId
            ));
        })];
    }

    private static function unknownGame(): RuntimeException
    {
        return new RuntimeException('There is no such game.');
    }
}
