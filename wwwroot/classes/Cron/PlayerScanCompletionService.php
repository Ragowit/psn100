<?php

declare(strict_types=1);

namespace PSN100\Cron;

use DateTimeImmutable;
use PDO;
use PDOException;
use PSN100\GameAvailabilityStatus;
use PSN100\PlayerStatus;
use PSN100\PlayStationTrophyLevelCalculator;
use PSN100\TrophyCounts;
use PSN100\TrophyRarityName;

/**
 * Recalculates player trophy totals, PSN level/progress, status, and rarity rollups
 * after a scan completes.
 */
final readonly class PlayerScanCompletionService
{
    public function __construct(private PDO $database)
    {
    }

    public function recalculatePlayerTrophyStatsAndStatus(
        string $accountId,
        int $totalTrophiesSony,
        string $recheck,
    ): PlayerScanCompletionResult {
        $titles = $this->fetchTitleSummary($accountId);
        $this->saveTrophiesAndLevel($accountId, TrophyCounts::fromRow($titles));

        $ourTotalTrophies = $this->fetchNpwrTrophyCount($accountId);

        if ($ourTotalTrophies > $totalTrophiesSony) {
            $this->recountNpwrTrophies($accountId);
        }

        if ($ourTotalTrophies !== $totalTrophiesSony && $recheck !== '') {
            return PlayerScanCompletionResult::continueScan();
        }

        $lastUpdatedDate = $titles['last_updated_date'];
        $updatedWithinAYear = $lastUpdatedDate !== null
            && new DateTimeImmutable((string) $lastUpdatedDate) >= new DateTimeImmutable('-1 year');
        $this->saveStatus(
            $accountId,
            $updatedWithinAYear ? PlayerStatus::NORMAL : PlayerStatus::INACTIVE,
            $totalTrophiesSony
        );

        return PlayerScanCompletionResult::completed();
    }

    public function finalizeSuccessfulScan(string $accountId, string $currentOnlineId): void
    {
        $this->updatePlayerLastScannedAt($accountId);
        $this->removePlayerFromScanQueue($currentOnlineId);
    }

    public function updatePlayerLastScannedAt(string $accountId): void
    {
        $query = $this->database->prepare("UPDATE player
            SET    last_updated_date = Now()
            WHERE  account_id = :account_id ");
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }

    public function removePlayerFromScanQueue(string $currentOnlineId): void
    {
        $query = $this->database->prepare("DELETE FROM player_queue
            WHERE  online_id = :online_id ");
        // Use the current PSN name; profile sync may have updated the queue row after a rename.
        $query->bindValue(':online_id', $currentOnlineId, PDO::PARAM_STR);
        $query->execute();
    }

    public function updateRarityPointsForActivePlayer(string $accountId): void
    {
        $query = $this->database->prepare('SELECT
                p.status
            FROM
                player p
            WHERE
                p.account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
        $playerStatus = $query->fetchColumn();

        if (PlayerStatus::fromValue((int) $playerStatus) !== PlayerStatus::NORMAL) {
            return;
        }

        $totals = $this->fetchRarityTotals($accountId);
        $this->executeWithDeadlockRetry(fn () => $this->saveRarityTotals($accountId, $totals));
    }

    /**
     * The trophies that count towards the PSN level, which are those in games with a normal status, and
     * when any of the player's games was last updated.
     *
     * @return array<string, int|string|null>
     */
    private function fetchTitleSummary(string $accountId): array
    {
        $normalGameStatus = GameAvailabilityStatus::NORMAL->value;

        $query = $this->database->prepare(
            <<<SQL
            SELECT
                SUM(CASE WHEN ttm.status = {$normalGameStatus} THEN ttp.bronze END) AS bronze,
                SUM(CASE WHEN ttm.status = {$normalGameStatus} THEN ttp.silver END) AS silver,
                SUM(CASE WHEN ttm.status = {$normalGameStatus} THEN ttp.gold END) AS gold,
                SUM(CASE WHEN ttm.status = {$normalGameStatus} THEN ttp.platinum END) AS platinum,
                MAX(ttp.last_updated_date) AS last_updated_date
            FROM trophy_title_player ttp
            LEFT JOIN trophy_title_meta ttm ON ttm.np_communication_id = ttp.np_communication_id
            WHERE ttp.account_id = :account_id
            SQL
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        /** @var array<string, int|string|null> $summary */
        $summary = $query->fetch(PDO::FETCH_ASSOC);

        return $summary;
    }

    private function saveTrophiesAndLevel(string $accountId, TrophyCounts $trophies): void
    {
        $points = PlayStationTrophyLevelCalculator::calculateTrophyPoints(
            $trophies->bronze,
            $trophies->silver,
            $trophies->gold,
            $trophies->platinum
        );
        $levelAndProgress = PlayStationTrophyLevelCalculator::calculate($points);

        $query = $this->database->prepare("UPDATE player
            SET    bronze = :bronze,
                silver = :silver,
                gold = :gold,
                platinum = :platinum,
                level = :level,
                progress = :progress,
                points = :points
            WHERE  account_id = :account_id ");
        $query->bindValue(':bronze', $trophies->bronze, PDO::PARAM_INT);
        $query->bindValue(':silver', $trophies->silver, PDO::PARAM_INT);
        $query->bindValue(':gold', $trophies->gold, PDO::PARAM_INT);
        $query->bindValue(':platinum', $trophies->platinum, PDO::PARAM_INT);
        $query->bindValue(':level', $levelAndProgress['level'], PDO::PARAM_INT);
        $query->bindValue(':progress', $levelAndProgress['progress'], PDO::PARAM_INT);
        $query->bindValue(':points', $points, PDO::PARAM_INT);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }

    private function fetchNpwrTrophyCount(string $accountId): int
    {
        $query = $this->database->prepare('SELECT trophy_count_npwr FROM player WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        return (int) $query->fetchColumn();
    }

    /**
     * Same rule as the trophy_earned triggers: NPWR titles only, so MERGE titles are excluded.
     */
    private function recountNpwrTrophies(string $accountId): void
    {
        $query = $this->database->prepare(
            "UPDATE `player` SET trophy_count_npwr = (SELECT COUNT(*) FROM `trophy_earned` te "
            . "JOIN `trophy` t ON t.id = te.trophy_id WHERE te.account_id = :account_id AND te.earned = 1 "
            . "AND t.np_communication_id LIKE 'NPWR%') WHERE account_id = :account_id"
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }

    private function saveStatus(string $accountId, PlayerStatus $status, int $totalTrophiesSony): void
    {
        $flaggedStatus = PlayerStatus::FLAGGED->value;

        $query = $this->database->prepare("UPDATE
                player p
            SET
                p.status = :status,
                p.trophy_count_sony = :trophy_count_sony
            WHERE
                p.account_id = :account_id
                AND p.status != {$flaggedStatus}
            ");
        $query->bindValue(':status', $status->value, PDO::PARAM_INT);
        $query->bindValue(':trophy_count_sony', $totalTrophiesSony, PDO::PARAM_INT);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * Trophies in games without a normal status, and unobtainable ones, have no points and no rarity.
     *
     * @return array<string, int> by column of the player table
     */
    private function fetchRarityTotals(string $accountId): array
    {
        $columns = [];

        foreach (['', 'in_game_'] as $prefix) {
            $columns[] = "SUM(tm.{$prefix}rarity_point) AS {$prefix}rarity_points";

            foreach (TrophyRarityName::cases() as $rarity) {
                if ($rarity !== TrophyRarityName::None) {
                    $columns[] = "COUNT(CASE WHEN tm.{$prefix}rarity_name = {$rarity->toSqlLiteral()} THEN 1 END)"
                        . " AS {$prefix}" . strtolower($rarity->value);
                }
            }
        }

        $query = $this->database->prepare(
            'SELECT ' . implode(', ', $columns) . '
            FROM trophy_earned te
            JOIN trophy_meta tm ON tm.trophy_id = te.trophy_id
            WHERE te.account_id = :account_id AND te.earned = 1'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        /** @var array<string, int|string|null> $totals */
        $totals = $query->fetch(PDO::FETCH_ASSOC);

        return array_map(intval(...), $totals);
    }

    /**
     * @param array<string, int> $totals by column of the player table
     */
    private function saveRarityTotals(string $accountId, array $totals): void
    {
        $normalPlayerStatus = PlayerStatus::NORMAL->value;
        $assignments = array_map(static fn (string $column): string => "{$column} = :{$column}", array_keys($totals));

        $query = $this->database->prepare(
            'UPDATE player SET ' . implode(', ', $assignments) . "
            WHERE account_id = :account_id AND status = {$normalPlayerStatus}"
        );

        foreach ($totals as $column => $total) {
            $query->bindValue(":{$column}", $total, PDO::PARAM_INT);
        }

        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }

    /**
     * @param \Closure(): void $operation
     */
    private function executeWithDeadlockRetry(\Closure $operation, int $maxAttempts = 3): void
    {
        $attempt = 0;

        while (true) {
            try {
                $operation();
                return;
            } catch (PDOException $exception) {
                if (!$this->isDeadlockException($exception) || $attempt >= $maxAttempts) {
                    throw $exception;
                }

                $attempt++;
                usleep(200000);
            }
        }
    }

    private function isDeadlockException(PDOException $exception): bool
    {
        return $exception->getCode() === '40001'
            || (($exception->errorInfo[1] ?? null) === 1213);
    }
}
