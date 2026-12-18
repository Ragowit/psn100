<?php

declare(strict_types=1);

namespace PSN100;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

final readonly class TrophyCalculator
{
    private const int BRONZE_SCORE = 15;
    private const int SILVER_SCORE = 30;
    private const int GOLD_SCORE = 90;
    private const string TROPHY_TITLE_PLAYER_UPSERT_TEMPLATE = 'INSERT INTO trophy_title_player (
            np_communication_id,
            account_id,
            bronze,
            silver,
            gold,
            platinum,
            progress,
            last_updated_date,
            first_trophy_date,
            last_trophy_date
        )
        VALUES (
            :np_communication_id,
            :account_id,
            :bronze,
            :silver,
            :gold,
            :platinum,
            :progress,
            :last_updated_date,
            :first_trophy_date,
            :last_trophy_date
        ) AS new
        ON DUPLICATE KEY UPDATE
            bronze = new.bronze,
            silver = new.silver,
            gold = new.gold,
            platinum = new.platinum,
            progress = new.progress,
            last_updated_date = %s,
            first_trophy_date = new.first_trophy_date,
            last_trophy_date = new.last_trophy_date';

    public function __construct(
        private PDO $database
    ) {
    }

    private function clampProgress(int $progress): int
    {
        return max(0, min(100, $progress));
    }

    /**
     * @param array<string, int|string|null> $trophyTypes
     * @return array{bronze: int, silver: int, gold: int, platinum: int}
     */
    private function normalizeTrophyTypes(array $trophyTypes): array
    {
        return [
            'bronze' => (int) ($trophyTypes['bronze'] ?? 0),
            'silver' => (int) ($trophyTypes['silver'] ?? 0),
            'gold' => (int) ($trophyTypes['gold'] ?? 0),
            'platinum' => (int) ($trophyTypes['platinum'] ?? 0),
        ];
    }

    /**
     * @param array{bronze: int, silver: int, gold: int, platinum: int} $trophyTypes
     */
    private function calculateScore(array $trophyTypes): int
    {
        return $trophyTypes['bronze'] * self::BRONZE_SCORE
            + $trophyTypes['silver'] * self::SILVER_SCORE
            + $trophyTypes['gold'] * self::GOLD_SCORE;
    }

    /**
     * @param array{bronze: int, silver: int, gold: int, platinum: int} $trophyTypes
     */
    private function calculateProgress(array $trophyTypes, int $maxScore, bool $titleHavePlatinum): int
    {
        if ($maxScore === 0) {
            return 100;
        }

        $userScore = $this->calculateScore($trophyTypes);
        $progress = (int) floor(($userScore / $maxScore) * 100);

        if ($userScore !== 0 && $progress === 0) {
            $progress = 1;
        }

        if ($progress === 100 && $trophyTypes['platinum'] === 0 && $titleHavePlatinum) {
            $progress = 99;
        }

        return $this->clampProgress($progress);
    }

    public function recalculateTrophyGroup(string $npCommunicationId, string $groupId, string $accountId): void
    {
        $obtainableStatus = TrophyMetaStatus::Obtainable->value;

        $query = $this->database->prepare(
            "SELECT t.type, COUNT(*) AS count
            FROM trophy t
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE t.np_communication_id = :np_communication_id
                AND t.group_id = :group_id
                AND tm.status = {$obtainableStatus}
            GROUP BY t.type"
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->execute();
        /** @var array<string, int|string|null> $trophyTypes */
        $trophyTypes = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $trophyTypes = $this->normalizeTrophyTypes($trophyTypes);

        $titleHavePlatinum = $trophyTypes['platinum'] > 0;

        $query = $this->database->prepare(
            'UPDATE trophy_group
            SET bronze = :bronze,
                silver = :silver,
                gold = :gold,
                platinum = :platinum
            WHERE np_communication_id = :np_communication_id
                AND group_id = :group_id'
        );
        $query->bindValue(':bronze', $trophyTypes['bronze'], PDO::PARAM_INT);
        $query->bindValue(':silver', $trophyTypes['silver'], PDO::PARAM_INT);
        $query->bindValue(':gold', $trophyTypes['gold'], PDO::PARAM_INT);
        $query->bindValue(':platinum', $trophyTypes['platinum'], PDO::PARAM_INT);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->execute();

        $maxScore = $this->calculateScore($trophyTypes);

        $query = $this->database->prepare(
            "SELECT t.type, COUNT(t.type) AS count
            FROM trophy t
            JOIN trophy_earned te ON te.trophy_id = t.id
            JOIN trophy_meta tm ON tm.trophy_id = t.id
            WHERE te.account_id = :account_id
                AND t.np_communication_id = :np_communication_id
                AND t.group_id = :group_id
                AND te.earned = 1
                AND tm.status = {$obtainableStatus}
            GROUP BY t.type"
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->execute();
        /** @var array<string, int|string|null> $earnedTrophyTypes */
        $earnedTrophyTypes = $query->fetchAll(PDO::FETCH_KEY_PAIR);
        $earnedTrophyTypes = $this->normalizeTrophyTypes($earnedTrophyTypes);

        $progress = $this->calculateProgress($earnedTrophyTypes, $maxScore, $titleHavePlatinum);

        $query = $this->database->prepare(
            'INSERT INTO trophy_group_player (
                np_communication_id,
                group_id,
                account_id,
                bronze,
                silver,
                gold,
                platinum,
                progress
            )
            VALUES (
                :np_communication_id,
                :group_id,
                :account_id,
                :bronze,
                :silver,
                :gold,
                :platinum,
                :progress
            ) AS new
            ON DUPLICATE KEY UPDATE
                bronze = new.bronze,
                silver = new.silver,
                gold = new.gold,
                platinum = new.platinum,
                progress = new.progress'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':group_id', $groupId, PDO::PARAM_STR);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':bronze', $earnedTrophyTypes['bronze'], PDO::PARAM_INT);
        $query->bindValue(':silver', $earnedTrophyTypes['silver'], PDO::PARAM_INT);
        $query->bindValue(':gold', $earnedTrophyTypes['gold'], PDO::PARAM_INT);
        $query->bindValue(':platinum', $earnedTrophyTypes['platinum'], PDO::PARAM_INT);
        $query->bindValue(':progress', $progress, PDO::PARAM_INT);
        $query->execute();
    }

    public function recalculateTrophyTitle(
        string $npCommunicationId,
        string $lastUpdateDate,
        bool $newTrophies,
        string $accountId,
        bool $merge
    ): void {
        $query = $this->database->prepare(
            'SELECT SUM(bronze) AS bronze,
                SUM(silver) AS silver,
                SUM(gold) AS gold,
                SUM(platinum) AS platinum
            FROM trophy_group
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
        /** @var array<string, int|string|null>|false $trophiesRow */
        $trophiesRow = $query->fetch(PDO::FETCH_ASSOC);
        $trophies = $this->normalizeTrophyTypes(is_array($trophiesRow) ? $trophiesRow : []);

        $query = $this->database->prepare(
            'UPDATE trophy_title
            SET bronze = :bronze,
                silver = :silver,
                gold = :gold,
                platinum = :platinum
            WHERE np_communication_id = :np_communication_id'
        );
        $query->bindValue(':bronze', $trophies['bronze'], PDO::PARAM_INT);
        $query->bindValue(':silver', $trophies['silver'], PDO::PARAM_INT);
        $query->bindValue(':gold', $trophies['gold'], PDO::PARAM_INT);
        $query->bindValue(':platinum', $trophies['platinum'], PDO::PARAM_INT);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();

        $titleHavePlatinum = $trophies['platinum'] === 1;
        $maxScore = $this->calculateScore($trophies);

        if ($newTrophies) {
            // Set-based refresh for other owners when the title's max score changes.
            // Mirrors calculateProgress() / clampProgress() without per-row round-trips.
            $updateProgress = $this->database->prepare(
                'UPDATE trophy_title_player
                SET progress = CASE
                    WHEN :max_score = 0 THEN 100
                    ELSE LEAST(
                        100,
                        GREATEST(
                            0,
                            CASE
                                WHEN (bronze * 15 + silver * 30 + gold * 90) != 0
                                    AND FLOOR((bronze * 15 + silver * 30 + gold * 90) / :max_score * 100) = 0
                                THEN 1
                                WHEN FLOOR((bronze * 15 + silver * 30 + gold * 90) / :max_score * 100) = 100
                                    AND :title_have_platinum = 1
                                    AND platinum = 0
                                THEN 99
                                ELSE FLOOR((bronze * 15 + silver * 30 + gold * 90) / :max_score * 100)
                            END
                        )
                    )
                END
                WHERE np_communication_id = :np_communication_id
                    AND account_id != :account_id'
            );
            $updateProgress->bindValue(':max_score', $maxScore, PDO::PARAM_INT);
            $updateProgress->bindValue(':title_have_platinum', $titleHavePlatinum ? 1 : 0, PDO::PARAM_INT);
            $updateProgress->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
            $updateProgress->bindValue(':account_id', $accountId, PDO::PARAM_STR);
            $updateProgress->execute();
        }

        $query = $this->database->prepare(
            'SELECT SUM(bronze) AS bronze,
                SUM(silver) AS silver,
                SUM(gold) AS gold,
                SUM(platinum) AS platinum
            FROM trophy_group_player
            WHERE account_id = :account_id
                AND np_communication_id = :np_communication_id'
        );
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->execute();
        /** @var array<string, int|string|null>|false $playerTrophiesRow */
        $playerTrophiesRow = $query->fetch(PDO::FETCH_ASSOC);
        $playerTrophies = $this->normalizeTrophyTypes(is_array($playerTrophiesRow) ? $playerTrophiesRow : []);

        $progress = $this->calculateProgress($playerTrophies, $maxScore, $titleHavePlatinum);

        $dateTimeObject = DateTimeImmutable::createFromFormat('Y-m-d\\TH:i:s\\Z', $lastUpdateDate);

        if ($dateTimeObject === false) {
            throw new InvalidArgumentException(sprintf('Invalid trophy title update date format: %s', $lastUpdateDate));
        }

        $dtAsTextForInsert = $dateTimeObject->format('Y-m-d H:i:s');

        $trophyDates = $this->database->prepare(
            'SELECT MIN(te.earned_date) AS first_trophy_date, MAX(te.earned_date) AS last_trophy_date
            FROM trophy t
            JOIN trophy_earned te ON te.trophy_id = t.id
            WHERE t.np_communication_id = :np_communication_id
                AND te.account_id = :account_id
                AND te.earned = 1'
        );
        $trophyDates->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $trophyDates->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $trophyDates->execute();
        /** @var array{first_trophy_date: ?string, last_trophy_date: ?string}|false $trophyDatesRow */
        $trophyDatesRow = $trophyDates->fetch(PDO::FETCH_ASSOC);
        $firstTrophyDate = is_array($trophyDatesRow) ? $trophyDatesRow['first_trophy_date'] : null;
        $lastTrophyDate = is_array($trophyDatesRow) ? $trophyDatesRow['last_trophy_date'] : null;

        $lastUpdatedDateExpression = match ($merge) {
            true => 'GREATEST(trophy_title_player.last_updated_date, new.last_updated_date)',
            false => 'new.last_updated_date',
        };
        $query = $this->database->prepare(sprintf(
            self::TROPHY_TITLE_PLAYER_UPSERT_TEMPLATE,
            $lastUpdatedDateExpression
        ));

        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->bindValue(':bronze', $playerTrophies['bronze'], PDO::PARAM_INT);
        $query->bindValue(':silver', $playerTrophies['silver'], PDO::PARAM_INT);
        $query->bindValue(':gold', $playerTrophies['gold'], PDO::PARAM_INT);
        $query->bindValue(':platinum', $playerTrophies['platinum'], PDO::PARAM_INT);
        $query->bindValue(':progress', $progress, PDO::PARAM_INT);
        $query->bindValue(':last_updated_date', $dtAsTextForInsert, PDO::PARAM_STR);
        $query->bindValue(
            ':first_trophy_date',
            $firstTrophyDate,
            $firstTrophyDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
        $query->bindValue(
            ':last_trophy_date',
            $lastTrophyDate,
            $lastTrophyDate === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
        $query->execute();
    }
}
