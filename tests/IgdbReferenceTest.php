<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbReference;

require_once __DIR__ . '/TestCase.php';

final class IgdbReferenceTest extends TestCase
{
    public function testParsesIdsAndIgdbUrls(): void
    {
        $this->assertSame(7334, IgdbReference::tryParse(' 7334 ')?->id);
        $this->assertSame('bloodborne', IgdbReference::tryParse('https://www.igdb.com/games/bloodborne')?->slug);
        $this->assertSame('bloodborne', IgdbReference::tryParse('http://igdb.com/games/Bloodborne/')?->slug);
        $this->assertSame(
            'grand-theft-auto-vi',
            IgdbReference::tryParse('https://www.igdb.com/games/grand-theft-auto-vi#media')?->slug
        );
    }

    public function testRejectsOtherInput(): void
    {
        foreach (
            [
                '',
                '0',
                '-5',
                '4294967296',
                'bloodborne',
                'https://example.com/games/bloodborne',
                'https://www.igdb.com/companies/fromsoftware',
                'https://www.igdb.com/games/"><script>',
            ] as $input
        ) {
            $this->assertSame(null, IgdbReference::tryParse($input), 'Rejects ' . $input);
        }
    }

    public function testStorageKeepsNumericSlugsApartFromIds(): void
    {
        $slug = IgdbReference::tryParse('https://www.igdb.com/games/1942');
        $this->assertSame('slug:1942', $slug?->toStorage());
        $this->assertSame('1942', IgdbReference::fromStorage('slug:1942')?->slug);
        $this->assertSame(null, IgdbReference::fromStorage('slug:1942')?->id);

        $this->assertSame('id:1942', IgdbReference::forId(1942)->toStorage());
        $this->assertSame(1942, IgdbReference::fromStorage('id:1942')?->id);
        $this->assertSame(null, IgdbReference::fromStorage('garbage'));
    }
}
