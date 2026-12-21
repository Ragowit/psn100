<?php

declare(strict_types=1);

use PSN100\GameCardImageLoading;

require_once __DIR__ . '/TestCase.php';

final class GameCardImageLoadingTest extends TestCase
{
    public function testFirstRowIsPrioritizedAndTheRestIsLazy(): void
    {
        $this->assertSame('fetchpriority="high"', GameCardImageLoading::forIndex(0)->value);
        $this->assertSame('fetchpriority="high"', GameCardImageLoading::forIndex(3)->value);
        $this->assertSame('loading="lazy"', GameCardImageLoading::forIndex(4)->value);
        $this->assertSame('loading="lazy"', GameCardImageLoading::forIndex(39)->value);
    }

    public function testGameListUsesTheLoadingHints(): void
    {
        $template = (string) file_get_contents(__DIR__ . '/../wwwroot/games.php');

        $this->assertTrue(str_contains($template, '<img <?= GameCardImageLoading::forIndex($gameIndex)->value; ?>'));
    }
}
