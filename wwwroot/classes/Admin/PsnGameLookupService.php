<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Catalog\CatalogTitle;
use PSN100\Catalog\TitleFetcher;
use PSN100\PlayStation\PsnClient;
use RuntimeException;

/**
 * Shows an admin what Sony has about a game.
 */
final readonly class PsnGameLookupService
{
    /**
     * @param \Closure(): PsnClient $clientFactory logs in to a worker account
     */
    public function __construct(
        private PDO $database,
        private \Closure $clientFactory,
        private TitleFetcher $titleFetcher = new TitleFetcher(),
    ) {
    }

    #[\NoDiscard]
    public static function fromDatabase(PDO $database): self
    {
        $authenticator = PlayStationWorkerAuthenticator::fromWorkerService(new WorkerService($database));

        return new self(
            $database,
            static fn (): PsnClient => PsnClient::fromLogin($authenticator->authenticateWithNextAvailableWorker()),
        );
    }

    /**
     * @return array<string, mixed> The game, and Sony's two answers about it.
     */
    public function lookupByGameId(string $gameId): array
    {
        if (!ctype_digit($gameId)) {
            throw new RuntimeException('Game ID must be a numeric value.');
        }

        $game = CatalogTitle::find($this->database, (int) $gameId)
            ?? throw new RuntimeException(sprintf('Game ID "%s" was not found.', $gameId));

        if (!$game->isFromSony()) {
            throw new RuntimeException('Sony does not know this game. It has been merged here from other games.');
        }

        [$groups, $trophies] = $this->titleFetcher->fetchAnswers(
            ($this->clientFactory)(),
            $game->npCommunicationId,
            $game->npServiceName->value
        );

        return [
            'game' => [
                'id' => $game->id,
                'name' => $game->name,
                'npCommunicationId' => $game->npCommunicationId,
            ],
            'trophyGroups' => $groups,
            'trophies' => $trophies,
        ];
    }
}
