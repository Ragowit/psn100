<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PDOException;

/**
 * Country codes of ranked players, for the country dropdown.
 */
final readonly class CountryFilterRepository
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Reads player_ranking_total, which PlayerRankingUpdater refreshes after each
     * ranking rebuild. Falls back to the player table while that table is missing
     * or empty; the fallback is served by idx_player_status_country_account.
     *
     * @return list<string>
     */
    #[\NoDiscard]
    public function findCountryCodes(): array
    {
        $codes = $this->fetchFromRankingTotals();

        if ($codes !== []) {
            return $codes;
        }

        $query = $this->database->prepare(
            'SELECT DISTINCT country FROM player WHERE status = :status'
        );
        $query->bindValue(':status', PlayerStatus::NORMAL->value, PDO::PARAM_INT);
        $query->execute();

        return self::toCodeList($query->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @return list<string>
     */
    private function fetchFromRankingTotals(): array
    {
        try {
            $query = $this->database->prepare(
                'SELECT country FROM player_ranking_total WHERE players > 0'
            );
            $query->execute();
        } catch (PDOException $exception) {
            if (self::isMissingTable($exception)) {
                return [];
            }

            throw $exception;
        }

        return self::toCodeList($query->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param array<mixed> $values
     * @return list<string>
     */
    private static function toCodeList(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }

    private static function isMissingTable(PDOException $exception): bool
    {
        return ($exception->errorInfo[1] ?? null) === 1146
            || str_contains($exception->getMessage(), 'no such table');
    }
}
