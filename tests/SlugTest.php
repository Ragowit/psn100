<?php

declare(strict_types=1);

use PSN100\Slug;

require_once __DIR__ . '/TestCase.php';

final class SlugTest extends TestCase
{
    public function testTheNameIsWrittenWithLowercaseLettersDigitsAndHyphens(): void
    {
        $names = [
            '  God of War: Ragnarök & Friends  ' => '7-god-of-war-ragnarok-and-friends',
            '100% Ready for 2024' => '7-100percent-ready-for-2024',
            'Collar × Malice: Unlimited' => '7-collar-malice-unlimited',
            '★ game' => '7-game',
            'Hello → World' => '7-hello-world',
            'Café™' => '7-cafe',
        ];

        foreach ($names as $name => $slug) {
            $this->assertSame($slug, Slug::create(7, (string) $name));
        }
    }

    public function testANameWithoutLettersAndDigitsLeavesOnlyTheId(): void
    {
        $this->assertSame('7', Slug::create(7, '★'));
        $this->assertSame('7', Slug::create('7', ''));
    }
}
