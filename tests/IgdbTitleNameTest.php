<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbTitleName;

require_once __DIR__ . '/TestCase.php';

final class IgdbTitleNameTest extends TestCase
{
    public function testSearchTermDropsMarksAndTrailingTags(): void
    {
        $this->assertSame("Marvel's Spider-Man", IgdbTitleName::searchTerm('Marvel’s Spider-Man™'));
        $this->assertSame('Persona 5 Royal', IgdbTitleName::searchTerm('Persona 5 Royal (PS4) [EU]'));
        $this->assertSame('Uncharted 4', IgdbTitleName::searchTerm('Uncharted 4 Trophies'));
        $this->assertSame('Stray', IgdbTitleName::searchTerm('Stray (PS4 & PS5)'));
        $this->assertSame('Doom (2016)', IgdbTitleName::searchTerm('Doom (2016)'), 'Only known tags are dropped.');
    }

    public function testKeyComparesNamesLoosely(): void
    {
        $this->assertSame(IgdbTitleName::key("Marvel's Spider-Man"), IgdbTitleName::key('MARVEL’S SPIDER-MAN™'));
        $this->assertSame(IgdbTitleName::key('Ratchet & Clank'), IgdbTitleName::key('Ratchet and Clank'));
        $this->assertSame('astro bot', IgdbTitleName::key('ASTRO BOT (PS5)'));
        $this->assertSame('pokemon', IgdbTitleName::key('Pokémon'));
        $this->assertFalse(IgdbTitleName::key('Ratchet & Clank') === IgdbTitleName::key('Ratchet & Clank: Rift Apart'));
        $this->assertSame('', IgdbTitleName::key('™ (PS4)'));
    }
}
