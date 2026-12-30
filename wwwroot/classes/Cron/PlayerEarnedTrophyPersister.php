<?php

declare(strict_types=1);

namespace PSN100\Cron;

use PDO;
use PSN100\Merge\MergedTrophyCopier;
use PSN100\PlayStation\UserTrophy;
use RuntimeException;

/**
 * Saves the trophies a player has earned or started in a title, and passes them on to the title it is
 * merged into.
 */
final readonly class PlayerEarnedTrophyPersister
{
    private MergedTrophyCopier $mergedTrophyCopier;

    public function __construct(private PDO $database)
    {
        $this->mergedTrophyCopier = new MergedTrophyCopier($database);
    }

    /**
     * @param list<UserTrophy> $trophies the player's progress on every trophy in the title
     */
    public function persistTrophies(string $npCommunicationId, string $accountId, array $trophies): void
    {
        $rows = $this->createRows($npCommunicationId, $accountId, $trophies);

        if ($rows === []) {
            return;
        }

        $this->saveRows($rows);
        $this->mergedTrophyCopier->copyPlayerTrophies($npCommunicationId, $accountId);
    }

    /**
     * @param list<UserTrophy> $trophies
     * @return list<array{int, string, string|null, int|null, int}> trophy id, account id, earned date,
     *     progress and earned of the trophies that the player has earned or started
     */
    private function createRows(string $npCommunicationId, string $accountId, array $trophies): array
    {
        $trophyIds = $this->fetchTrophyIds($npCommunicationId);
        $rows = [];

        foreach ($trophies as $trophy) {
            $progress = $trophy->progress() === '' ? null : (int) $trophy->progress();

            if (!$trophy->earned() && ($progress === null || $progress <= 0)) {
                continue;
            }

            $trophyId = $trophyIds[$trophy->id()] ?? throw new RuntimeException(sprintf(
                'Trophy %s/%d does not exist; sync the title before its earned trophies.',
                $npCommunicationId,
                $trophy->id()
            ));
            $rows[] = [$trophyId, $accountId, $trophy->earnedDate(), $progress, $trophy->earned() ? 1 : 0];
        }

        return $rows;
    }

    /**
     * Sony identifies a trophy by its order id, which is unique within the title.
     *
     * @return array<int, int> trophy ids by order id
     */
    private function fetchTrophyIds(string $npCommunicationId): array
    {
        $query = $this->database->prepare(
            'SELECT order_id, id FROM trophy WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        return array_map(intval(...), $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * An earned trophy stays earned, and keeps the date it was saved with. One statement for all trophies, so that
     * they are written to disk together.
     *
     * @param non-empty-list<array{int, string, string|null, int|null, int}> $rows
     */
    private function saveRows(array $rows): void
    {
        $placeholders = implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?)'));

        $query = $this->database->prepare(
            <<<SQL
            INSERT INTO trophy_earned (trophy_id, account_id, earned_date, progress, earned)
            VALUES {$placeholders} AS new
            ON DUPLICATE KEY UPDATE
                earned_date = IF(trophy_earned.earned = 0, new.earned_date, trophy_earned.earned_date),
                progress = new.progress,
                earned = IF(trophy_earned.earned = 1, trophy_earned.earned, new.earned)
            SQL
        );
        $query->execute(array_merge(...$rows));
    }
}
