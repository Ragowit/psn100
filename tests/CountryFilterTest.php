<?php

declare(strict_types=1);

use PSN100\CountryFilterOption;
use PSN100\CountryFilterOptions;
use PSN100\CountryFilterRenderer;
use PSN100\CountryFilterRepository;
use PSN100\Utility;

require_once __DIR__ . '/TestCase.php';

final class CountryFilterTest extends TestCase
{
    public function testOptionsAreSortedByNameWithUnknownLast(): void
    {
        $options = CountryFilterOptions::fromCountryCodes(['zz', 'se', 'US', 'de', 'se'], null, new Utility());

        $codes = array_map(static fn (CountryFilterOption $option): string => $option->getCode(), $options->getOptions());
        $names = array_map(static fn (CountryFilterOption $option): string => $option->getName(), $options->getOptions());

        $this->assertSame(['de', 'se', 'us', 'zz'], $codes);
        $this->assertSame(['Germany', 'Sweden', 'United States', 'Unknown'], $names);
        $this->assertFalse($options->hasSelection());
    }

    public function testSelectedCountryIsMarkedAndAddedWhenMissing(): void
    {
        $options = CountryFilterOptions::fromCountryCodes(['se', 'us'], 'NO', new Utility());

        $selected = array_values(array_filter(
            $options->getOptions(),
            static fn (CountryFilterOption $option): bool => $option->isSelected()
        ));

        $this->assertTrue($options->hasSelection());
        $this->assertCount(1, $selected);
        $this->assertSame('no', $selected[0]->getCode());
        $this->assertCount(3, $options->getOptions());
    }

    public function testInvalidCodesAreIgnored(): void
    {
        $options = CountryFilterOptions::fromCountryCodes(['se', 'swe', '<b>', ''], '"><x', new Utility());

        $this->assertCount(1, $options->getOptions());
        $this->assertSame('se', $options->getOptions()[0]->getCode());
        $this->assertFalse($options->hasSelection());
    }

    public function testRendererMarksSelectionAndKeepsOtherFilters(): void
    {
        $options = CountryFilterOptions::fromCountryCodes(['se', 'us'], 'se', new Utility());

        $html = (new CountryFilterRenderer())->render(
            $options,
            ['avatar' => 'a"b', 'sort' => 'fastest', 'country' => 'se', 'page' => 3]
        );

        $this->assertStringContainsString('<select', $html);
        $this->assertStringContainsString('name="country"', $html);
        $this->assertStringContainsString('<option value="se" selected>Sweden</option>', $html);
        $this->assertStringContainsString('<option value="">All countries</option>', $html);
        $this->assertStringContainsString('<input type="hidden" name="avatar" value="a&quot;b">', $html);
        $this->assertStringContainsString('<input type="hidden" name="sort" value="fastest">', $html);
        $this->assertFalse(str_contains($html, 'name="page"'));
        $this->assertFalse(str_contains($html, 'type="hidden" name="country"'));
    }

    public function testRendererSelectsAllCountriesWithoutSelection(): void
    {
        $options = CountryFilterOptions::fromCountryCodes(['se'], null, new Utility());

        $html = (new CountryFilterRenderer())->render($options);

        $this->assertStringContainsString('<option value="" selected>All countries</option>', $html);
        $this->assertStringContainsString('<option value="se">Sweden</option>', $html);
    }

    public function testRepositoryReadsStoredTotals(): void
    {
        $pdo = $this->createDatabase();
        $pdo->exec('CREATE TABLE player_ranking_total (country TEXT PRIMARY KEY, players INTEGER NOT NULL)');
        $pdo->exec("INSERT INTO player_ranking_total (country, players) VALUES ('se', 5), ('us', 0), ('gb', 2)");

        $codes = (new CountryFilterRepository($pdo))->findCountryCodes();
        sort($codes);

        $this->assertSame(['gb', 'se'], $codes);
    }

    public function testRepositoryFallsBackToRankedPlayersWithoutTotals(): void
    {
        $pdo = $this->createDatabase();

        $codes = (new CountryFilterRepository($pdo))->findCountryCodes();
        sort($codes);

        $this->assertSame(['de', 'se'], $codes);
    }

    public function testRepositoryFallsBackWhenTotalsAreEmpty(): void
    {
        $pdo = $this->createDatabase();
        $pdo->exec('CREATE TABLE player_ranking_total (country TEXT PRIMARY KEY, players INTEGER NOT NULL)');

        $codes = (new CountryFilterRepository($pdo))->findCountryCodes();
        sort($codes);

        $this->assertSame(['de', 'se'], $codes);
    }

    private function createDatabase(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE player (account_id INTEGER PRIMARY KEY, country TEXT NOT NULL, status INTEGER NOT NULL)');
        $pdo->exec("INSERT INTO player (account_id, country, status) VALUES (1, 'se', 0), (2, 'se', 0), (3, 'de', 0), (4, 'fr', 1)");

        return $pdo;
    }
}
