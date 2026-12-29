<?php

declare(strict_types=1);

namespace PSN100;

use PDO;

/**
 * Country codes of ranked players, for the country dropdown.
 */
final readonly class CountryFilterRepository
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Reads player_ranking_total, which PlayerRankingUpdater refreshes after each update of the rankings.
     *
     * @return list<string>
     */
    #[\NoDiscard]
    public function findCountryCodes(): array
    {
        $query = $this->database->prepare('SELECT country FROM player_ranking_total WHERE players > 0');
        $query->execute();

        /** @var list<string> $codes */
        $codes = $query->fetchAll(PDO::FETCH_COLUMN);

        return $codes;
    }
}
