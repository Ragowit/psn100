<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\PsnException;
use PSN100\PlayStation\TrophySummary;
use PSN100\PlayStation\TrophyUser;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;

/**
 * Brings a player's games and trophies here up to date with Sony.
 *
 * Sony's list tells when the player's trophies in each game last changed, so only the games with another date than the
 * last time are read. They are saved one by one, and a scan that has to start over goes on with those that are left.
 */
final readonly class PlayerTrophyScanner
{
    /** This many games that are missing at once can be a mistake by Sony. */
    private const int MANY_GAMES = 50;

    private Psn100Logger $logger;
    private PlayerScanQueue $queue;
    private PlayerScanTrophyTitleRefresher $titleRefresher;
    private PlayerScanTrophyProgressSynchronizer $progressSynchronizer;
    private PlayerScanMissingGameConfirmer $missingGameConfirmer;
    private PlayerScanStaleGameDeletionService $gameDeletionService;
    private PlayerScanCompletionService $completionService;

    /**
     * @param \Closure(int): mixed $sleeper
     */
    public function __construct(
        private PDO $database,
        private ScanWorkerStatus $status,
        private ScanWorkerClients $clients,
        private PlayerScanRetries $retries,
        private PlayerScanTitleCatalogSynchronizer $catalogSynchronizer,
        \Closure $sleeper,
    ) {
        $this->logger = new Psn100Logger($database);
        $this->queue = new PlayerScanQueue($database);
        $this->titleRefresher = new PlayerScanTrophyTitleRefresher($this->logger, $sleeper);
        $this->progressSynchronizer = new PlayerScanTrophyProgressSynchronizer($database, $this->logger, $sleeper);
        $this->missingGameConfirmer = new PlayerScanMissingGameConfirmer(
            $clients->verificationClient(...),
            $sleeper
        );
        $this->gameDeletionService = new PlayerScanStaleGameDeletionService($database);
        $this->completionService = new PlayerScanCompletionService($database);
    }

    /**
     * @param TrophySummary $summary Read before the list, so it never has a trophy that the list leaves out.
     * @return bool False when Sony's data about the player can't be used, so others go first.
     * @throws PsnException
     * @throws RestartScanException
     */
    public function scan(PsnClient $client, TrophyUser $user, TrophySummary $summary): bool
    {
        $this->status->showMessage(sprintf('Fetching game list for %s.', $user->onlineId()));
        $savedDates = $this->fetchSavedDates($user->accountId());
        $titles = self::fetchTitles($user);
        $changedTitles = self::selectChangedTitles($titles, $savedDates);

        foreach ($changedTitles as $index => $title) {
            $title = $this->titleRefresher->refreshIfWrong($user, $title);
            $date = $title->lastUpdatedDate();

            if ($date === null) {
                $this->handleMissingDate($user, $title);

                return false;
            }

            $this->status->showTitle($title, $index + 1, count($changedTitles));

            // The first entry may have had another game's date.
            if ($date !== ($savedDates[$title->npCommunicationId()] ?? null)) {
                $this->scanTitle($client, $user, $title, $date);
            }
        }

        $this->deleteMissingGames($user, $titles, $savedDates);

        $isExplained = $this->completionService->recalculatePlayerTrophyStatsAndStatus(
            $user->accountId(),
            $summary->total()
        );

        // The player may have earned something in the meantime, or Sony's list may have been behind.
        if (!$isExplained && $this->retries->isFirst('number of trophies')) {
            throw new RestartScanException();
        }

        return true;
    }

    /**
     * @return array<string, string> When the player's trophies last changed, by game. The merged games are not here,
     *     because Sony doesn't know about them.
     */
    private function fetchSavedDates(string $accountId): array
    {
        $query = $this->database->prepare(
            "SELECT np_communication_id, last_updated_date
            FROM trophy_title_player
            WHERE account_id = :account_id AND np_communication_id LIKE 'N%'"
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        return $query->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * @return array<string, UserTrophyTitle> by the title's id
     */
    private static function fetchTitles(TrophyUser $user): array
    {
        $titles = [];

        foreach ($user->trophyTitles() as $title) {
            $titles[$title->npCommunicationId()] = $title;
        }

        return $titles;
    }

    /**
     * @param array<string, UserTrophyTitle> $titles
     * @param array<string, string> $savedDates
     * @return list<UserTrophyTitle> The oldest first, which is the order that games new to the site are added in.
     */
    private static function selectChangedTitles(array $titles, array $savedDates): array
    {
        $changedTitles = array_values(array_filter(
            $titles,
            static fn (UserTrophyTitle $title): bool => $title->lastUpdatedDate() === null
                || $title->lastUpdatedDate() !== ($savedDates[$title->npCommunicationId()] ?? null)
        ));
        usort(
            $changedTitles,
            static fn (UserTrophyTitle $left, UserTrophyTitle $right): int
                => ($left->lastUpdatedDate() ?? '') <=> ($right->lastUpdatedDate() ?? '')
        );

        return $changedTitles;
    }

    private function scanTitle(PsnClient $client, TrophyUser $user, UserTrophyTitle $title, string $date): void
    {
        $trophies = $this->progressSynchronizer->fetchTrophies($title);
        $isInCatalog = $this->catalogSynchronizer->synchronizeCatalog(
            $title,
            $trophies,
            $client,
            $this->clients->verificationClient(...)
        );

        if (!$isInCatalog) {
            throw new RestartScanException('Trophy catalog verification failed.', 60);
        }

        $this->progressSynchronizer->saveTrophies(
            $title->npCommunicationId(),
            $user->accountId(),
            $trophies,
            $date
        );
    }

    private function handleMissingDate(TrophyUser $user, UserTrophyTitle $title): void
    {
        if ($this->retries->isFirst('date of ' . $title->npCommunicationId())) {
            throw RestartScanException::afterInvalidAnswer($user->onlineId());
        }

        $this->logger->log(sprintf(
            'Failed to scan %s because trophy title %s still has an invalid last updated date after retrying.',
            $user->onlineId(),
            $title->npCommunicationId()
        ));
        $this->queue->postpone($user->onlineId(), $user->accountId());
    }

    /**
     * Deletes what the player has here from games that are no longer in their list. Those are games that they have
     * hidden, or deleted without having earned anything.
     *
     * @param array<string, UserTrophyTitle> $titles
     * @param array<string, string> $savedDates
     */
    private function deleteMissingGames(TrophyUser $user, array $titles, array $savedDates): void
    {
        $missingGames = array_keys(array_diff_key($savedDates, $titles));

        if ($missingGames === []) {
            return;
        }

        if ($titles === []) {
            $this->handleEmptyList($user);

            return;
        }

        if (count($missingGames) >= self::MANY_GAMES && $this->retries->isFirst('many missing games')) {
            throw new RestartScanException('Trophy title count lower than expected.', 60);
        }

        $this->status->showMessage(
            'Checking for up to 1 minute that games missing from the game list are really deleted.'
        );
        $deletedGames = $this->missingGameConfirmer->confirm($user, $missingGames);

        if ($deletedGames === null) {
            $this->handleEmptyList($user);

            return;
        }

        $this->gameDeletionService->deleteGames($user->accountId(), $deletedGames);
    }

    /**
     * More likely a mistake by Sony than a player who has hidden every game, however often it is repeated.
     */
    private function handleEmptyList(TrophyUser $user): void
    {
        if ($this->retries->isFirst('no games')) {
            throw new RestartScanException('No trophy titles returned.', 60);
        }

        $this->logger->log(sprintf(
            'Skipped deleting missing games for %s (%s) because no trophy titles were returned.',
            $user->onlineId(),
            $user->accountId()
        ));
    }
}
