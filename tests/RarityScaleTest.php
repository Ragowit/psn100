<?php

declare(strict_types=1);

use PSN100\RarityScale;
use PSN100\TrophyRarityName;

require_once __DIR__ . '/TestCase.php';

final class RarityScaleTest extends TestCase
{
    public function testEachScaleHasItsOwnLimits(): void
    {
        $percentages = [0.0, 0.02, 0.03, 0.2, 0.21, 1.0, 1.01, 2.0, 2.01, 5.0, 5.01, 10.0, 10.01, 20.0, 20.01, 60.0,
            60.01, 100.0];

        $this->assertSame(
            'Legendary 0-0.02, Epic 0.03-0.2, Rare 0.21-2, Uncommon 2.01-10, Common 10.01-100',
            $this->describe(RarityScale::Rarity, $percentages)
        );
        $this->assertSame(
            'Legendary 0-1, Epic 1.01-5, Rare 5.01-20, Uncommon 20.01-60, Common 60.01-100',
            $this->describe(RarityScale::Difficulty, $percentages)
        );
        // Players with the same rank can make the top 10,000 a few more than that.
        $this->assertSame(TrophyRarityName::Common, RarityScale::Rarity->getName(100.03));
    }

    public function testTheDatabaseGivesTheNameThatThePagesShow(): void
    {
        $database = new PDO('sqlite::memory:');

        foreach (RarityScale::cases() as $scale) {
            foreach ([0, 0.0049, 0.0249, 0.026, 0.2049, 0.206, 1.0049, 1.006, 10.0049, 60.006, 100, 100.03] as $percent) {
                $this->assertSame(
                    $scale->getName(round($percent, 2))->value,
                    $database->query("SELECT {$scale->toSqlCase((string) $percent)}")->fetchColumn(),
                    "{$scale->value} {$percent} %"
                );
            }
        }
    }

    /**
     * @param list<float> $percentages
     */
    private function describe(RarityScale $scale, array $percentages): string
    {
        $ranges = [];

        foreach ($percentages as $percent) {
            $name = $scale->getName($percent)->label();
            $ranges[$name] = [$ranges[$name][0] ?? $percent, $percent];
        }

        return implode(', ', array_map(
            static fn (string $name, array $range): string => "{$name} {$range[0]}-{$range[1]}",
            array_keys($ranges),
            $ranges
        ));
    }
}
