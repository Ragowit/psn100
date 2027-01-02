<?php

declare(strict_types=1);

require_once __DIR__ . '/TestCase.php';

/**
 * Every browser reads a date that is written as in the ECMAScript standard, "2026-12-30T12:00:00Z". Chrome and
 * Firefox also read "2026-12-30 12:00:00 UTC", but Safari doesn't, and the pages showed no dates there.
 */
final class ScriptDateTest extends TestCase
{
    public function testScriptsDoNotReadDatesThatEndWithTheNameOfATimeZone(): void
    {
        $scripts = glob(dirname(__DIR__) . '/wwwroot/js/*.js') ?: [];
        $wrong = array_filter(
            $scripts,
            static fn (string $script): bool
                => preg_match('/(?:new Date|Date\.parse)\([^)]*\b(?:UTC|GMT)\b/', (string) file_get_contents($script)) === 1
        );

        $this->assertTrue($scripts !== []);
        $this->assertSame([], array_map(basename(...), array_values($wrong)));
    }
}
