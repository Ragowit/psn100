<?php

declare(strict_types=1);

use PSN100\CountryFilterRepository;

require_once __DIR__ . '/MysqlTestCase.php';

final class CountryFilterRepositoryTest extends MysqlTestCase
{
    public function testFindsTheCountriesWithRankedPlayers(): void
    {
        $this->database->exec("INSERT INTO player_ranking_total (country, players) VALUES ('se', 5), ('us', 0), ('gb', 2)");

        $codes = new CountryFilterRepository($this->database)->findCountryCodes();
        sort($codes);

        $this->assertSame(['gb', 'se'], $codes);
    }
}
