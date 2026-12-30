<?php

declare(strict_types=1);

use PSN100\PlayerPage;

require_once __DIR__ . '/TestCase.php';

final class PlayerPageTest extends TestCase
{
    public function testEveryPageHasATemplateAndAnAddress(): void
    {
        $paths = [];

        foreach (PlayerPage::cases() as $page) {
            $this->assertTrue(is_file(__DIR__ . '/../wwwroot/' . $page->getTemplate()), "{$page->name} has no template.");
            $paths[] = $page->getPath('Ragowit');
        }

        $this->assertSame(
            [
                '/player/Ragowit',
                '/player/Ragowit/timeline',
                '/player/Ragowit/log',
                '/player/Ragowit/advisor',
                '/player/Ragowit/random',
                '/player/Ragowit/report',
            ],
            $paths
        );
    }
}
