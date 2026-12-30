<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\Catalog\CatalogChange;
use PSN100\Catalog\CatalogTitle;
use PSN100\Catalog\CatalogUpdater;
use PSN100\Catalog\TitleFetcher;
use PSN100\ChangelogEntryType;
use PSN100\ChangelogWriter;
use PSN100\PlayStation\PsnClient;
use PSN100\TrophyCalculator;
use RuntimeException;

/**
 * Fetches everything about a game from Sony again when an admin asks for it, and repairs what the players'
 * numbers for the game depend on.
 */
final readonly class GameRescanService
{
    /** The part of the progress, in percent, that saving the pictures takes. */
    private const int REFRESH_START = 25;

    private const int REFRESH_END = 70;

    private TrophyCalculator $trophyCalculator;

    private ChangelogWriter $changelog;

    /**
     * @param \Closure(): array{PsnClient, PsnClient} $clientFactory logs in to two worker accounts
     */
    public function __construct(
        private PDO $database,
        private \Closure $clientFactory,
        private TitleFetcher $titleFetcher,
        private CatalogUpdater $catalogUpdater,
    ) {
        $this->trophyCalculator = new TrophyCalculator($database);
        $this->changelog = new ChangelogWriter($database);
    }

    /**
     * @param \Closure(string): void $logPictureProblem
     */
    #[\NoDiscard]
    public static function fromDatabase(PDO $database, \Closure $logPictureProblem): self
    {
        $authenticator = PlayStationWorkerAuthenticator::fromWorkerService(new WorkerService($database));

        return new self(
            $database,
            static function () use ($authenticator): array {
                [$login, $verificationLogin] = $authenticator->authenticateTwoWorkers();

                return [PsnClient::fromLogin($login), PsnClient::fromLogin($verificationLogin)];
            },
            new TitleFetcher(),
            CatalogUpdater::fromDatabase($database, $logPictureProblem),
        );
    }

    /**
     * @param \Closure(int, string): void $onProgress receives the progress in percent and what is going on
     * @return list<CatalogChange>
     * @throws RuntimeException When the game can't be fetched. Nothing has been changed then.
     */
    public function rescan(int $gameId, \Closure $onProgress): array
    {
        $game = CatalogTitle::find($this->database, $gameId)
            ?? throw new RuntimeException('Unable to find the specified game.');

        if (!$game->isFromSony()) {
            throw new RuntimeException('Can only rescan original game entries.');
        }

        $onProgress(5, 'Signing in to two worker accounts…');
        [$client, $verificationClient] = ($this->clientFactory)();

        $onProgress(10, 'Fetching the game from the PlayStation Network…');
        $title = $this->titleFetcher->fetchVerified(
            $client,
            $verificationClient,
            $game->npCommunicationId,
            $game->npServiceName->value
        );

        $update = $this->catalogUpdater->refresh(
            $title,
            static function (int $done, int $total, string $name) use ($onProgress): void {
                $onProgress(
                    self::REFRESH_START + intdiv((self::REFRESH_END - self::REFRESH_START) * $done, $total),
                    sprintf('Refreshing "%s" (%d/%d)…', $name, $done, $total)
                );
            }
        );

        $onProgress(self::REFRESH_END, 'Recalculating player statistics…');
        $this->trophyCalculator->recalculateTitle($game->npCommunicationId);
        // Also repairs a progress that was wrong before the rescan.
        $this->trophyCalculator->recalculateProgress($game->npCommunicationId);
        $this->changelog->add(ChangelogEntryType::GAME_RESCAN, $gameId);

        return $update->describe();
    }
}
