<?php

declare(strict_types=1);

use PSN100\PlayerCountryCode;

require_once __DIR__ . '/TestCase.php';

final class PlayerCountryCodeTest extends TestCase
{
    public function testACountryHasItsEnglishName(): void
    {
        $this->assertSame('United States', PlayerCountryCode::getName(' us '));
        $this->assertSame('Unknown', PlayerCountryCode::getName(''));
        $this->assertSame('Unknown', PlayerCountryCode::getName(null));
        $this->assertSame('ABC', PlayerCountryCode::getName('abc'), 'A code without a country.');
    }
}
