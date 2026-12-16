<?php

declare(strict_types=1);

use PSN100\PlayerGamesFilter;
use PSN100\PlayerGamesSort;

require_once __DIR__ . '/TestCase.php';

final class PlayerGamesFilterTest extends TestCase
{
    public function testFromArrayIgnoresArraySearchWithoutWarnings(): void
    {
        $warnings = [];
        set_error_handler(static function (int $errno, string $errstr) use (&$warnings): bool {
            $warnings[] = $errstr;

            return true;
        });

        try {
            $filter = PlayerGamesFilter::fromArray(['search' => ['Game']]);
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $warnings);
        $this->assertSame('', $filter->getSearch());
        $this->assertSame(PlayerGamesSort::Date, $filter->getSort());
    }

    public function testFromArrayKeepsStringSearch(): void
    {
        $filter = PlayerGamesFilter::fromArray(['search' => 'Game']);

        $this->assertSame('Game', $filter->getSearch());
        $this->assertSame(PlayerGamesSort::Search, $filter->getSort());
    }
}
