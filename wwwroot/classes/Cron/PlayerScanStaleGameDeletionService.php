<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\TrophyCalculator;
use PSN100\TrophyMergeEarnedCopier;

/**
 * Deletes what a player has of games that are no longer in their list at Sony.
 */
final readonly class PlayerScanStaleGameDeletionService
{
    private TrophyMergeEarnedCopier $earnedCopier;
    private TrophyCalculator $trophyCalculator;

    public function __construct(private PDO $database)
    {
        $this->earnedCopier = new TrophyMergeEarnedCopier($database);
        $this->trophyCalculator = new TrophyCalculator($database);
    }

    /**
     * The game's row goes last. It is what makes the next scan delete the game again if this one is
     * interrupted; without it, whatever is left would stay for good.
     *
     * @param list<string> $games
     */
    public function deleteGames(string $accountId, array $games): void
    {
        foreach ($games as $game) {
            $this->deleteTrophies($accountId, $game);

            foreach ($this->findMergedGames($game) as $mergedGame) {
                $this->updateMergedGame($accountId, $mergedGame, $game);
            }

            $this->deleteGameRow($accountId, $game);
        }
    }

    /**
     * @return list<string>
     */
    private function findMergedGames(string $game): array
    {
        $query = $this->database->prepare(
            'SELECT DISTINCT parent_np_communication_id
            FROM trophy_merge
            WHERE child_np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $game, PDO::PARAM_STR);
        $query->execute();

        /** @var list<string> $mergedGames */
        $mergedGames = $query->fetchAll(PDO::FETCH_COLUMN);

        return $mergedGames;
    }

    /**
     * A merged game only has what the player's remaining games in it give, and goes with the last of them.
     */
    private function updateMergedGame(string $accountId, string $mergedGame, string $deletedGame): void
    {
        $lastUpdatedDate = $this->findLastUpdatedDateOfRemainingGames($accountId, $mergedGame, $deletedGame);

        if ($lastUpdatedDate === null) {
            $this->deleteTrophies($accountId, $mergedGame);
            $this->deleteGameRow($accountId, $mergedGame);

            return;
        }

        $this->earnedCopier->replacePlayerTrophies($mergedGame, $accountId);
        $this->trophyCalculator->recalculatePlayer($mergedGame, $accountId, $lastUpdatedDate);
    }

    private function findLastUpdatedDateOfRemainingGames(
        string $accountId,
        string $mergedGame,
        string $deletedGame,
    ): ?string {
        $query = $this->database->prepare(
            'SELECT MAX(ttp.last_updated_date)
            FROM trophy_title_player ttp
            WHERE ttp.account_id = :account_id
                AND ttp.np_communication_id <> :deleted_game
                AND ttp.np_communication_id IN (
                    SELECT child_np_communication_id
                    FROM trophy_merge
                    WHERE parent_np_communication_id = :merged_game
                )'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':deleted_game', $deletedGame, PDO::PARAM_STR);
        $query->bindValue(':merged_game', $mergedGame, PDO::PARAM_STR);
        $query->execute();

        $date = $query->fetchColumn();

        return is_string($date) ? $date : null;
    }

    private function deleteTrophies(string $accountId, string $npCommunicationId): void
    {
        $query = $this->database->prepare(
            'DELETE FROM trophy_earned WHERE account_id = :account_id AND trophy_id IN '
            . '(SELECT id FROM trophy WHERE np_communication_id = :np_communication_id)'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }

    private function deleteGameRow(string $accountId, string $npCommunicationId): void
    {
        $query = $this->database->prepare(
            'DELETE FROM trophy_title_player '
            . 'WHERE account_id = :account_id AND np_communication_id = :np_communication_id'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
    }
}
