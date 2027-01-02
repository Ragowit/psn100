<?php

declare(strict_types=1);

use PSN100\GameName\KnownNames;

require_once __DIR__ . '/MysqlTestCase.php';

final class KnownNamesTest extends MysqlTestCase
{
    public function testAWordIsSpelledAsInMostOfTheNames(): void
    {
        foreach (
            [
                ['rpg', ['Anime RPG: Isekai Journey', 'C.A.R.D.S. RPG: The Misty Battlefield'], 'RPG'],
                ['RPG', ['Anime RPG: Isekai Journey'], null],
                ['VR', ['Moss VR', 'Pinball FX VR', 'Doom VR', 'The Playroom Vr', 'Duck Season Vr'], 'VR'],
                ['VR', ['Moss VR', 'Pinball FX VR', 'The Playroom Vr', 'Duck Season Vr'], null],
                ['GT', ['Neon GT Racing', 'GTI Club+'], null],
                ['GT', ['Neon GT Racing', 'Super WGT'], null],
                ['GT', ['Mini GT', 'Neon-GT: Racing'], 'GT'],
                ['NO', ['There is no Game', 'Say no More'], null],
                ['WORLD', ['SUPER WORLD', 'MY WORLD 2', 'New World', 'Old World'], 'World'],
                ['ÉTÉ', ['Flowers: Été', 'Un Été'], 'Été'],
                ['F.', ['F. Game', 'Fa Game', 'Fa Show'], null],
                ['GAME', [], null],
            ] as [$word, $names, $expected]
        ) {
            $this->assertSame([$word, $expected], [$word, new KnownNames($names)->findSpelling($word)]);
        }
    }

    public function testASeriesNeedsTwoNamesWithASeparatorAndNoneWithout(): void
    {
        $names = ['Hot Wheels: Infinite Rush', 'HOT WHEELS - Monster Trucks'];
        $laterParts = ['Hot Wheels 2', 'Hot Wheels 3: Rush', 'Hot Wheels 4 Free', 'Hot Wheels V', 'Hot Wheels x Lego',
            'Hot Wheels & Friends', 'Hot Wheels + Cars', 'Hot Wheels and Cars', 'Hot Wheels vs. Cars', 'Hot Wheels'];

        $this->assertTrue(new KnownNames($names)->haveSeparatorAfter('Hot Wheels'));
        $this->assertTrue(new KnownNames($names)->haveSeparatorAfter('hot wheels'));
        $this->assertTrue(new KnownNames([...$names, ...$laterParts])->haveSeparatorAfter('Hot Wheels'));
        $this->assertTrue(new KnownNames([...$names, 'The Hot Wheels Show'])->haveSeparatorAfter('Hot Wheels'));
        $this->assertFalse(new KnownNames([$names[0], ...$laterParts])->haveSeparatorAfter('Hot Wheels'));
        $this->assertFalse(new KnownNames([$names[0], 'My Hot Wheels: Rush'])->haveSeparatorAfter('Hot Wheels'));

        foreach (['Hot Wheels Unleashed', 'Hot Wheels Xtreme', 'Hot Wheels 2K26', 'Hot Wheels Android'] as $name) {
            $this->assertFalse(new KnownNames([...$names, $name])->haveSeparatorAfter('Hot Wheels'), $name);
        }
    }

    public function testAnEditionNeedsThreeNamesWithASeparatorAndFewWithout(): void
    {
        $separated = ['Cubesc: Complete Edition', 'The Witcher 3: Wild Hunt - Complete Edition', 'Cubesc 2: Complete edition'];
        $others = ['CyberBlocker Complete Edition', 'Complete Edition', 'Cubesc: Complete Edition 2'];

        $this->assertTrue(new KnownNames($separated)->haveSeparatorBefore('Complete Edition'));
        $this->assertFalse(
            new KnownNames([$separated[0], $separated[1], $others[2]])->haveSeparatorBefore('Complete Edition')
        );
        $this->assertFalse(new KnownNames([...$separated, $others[0]])->haveSeparatorBefore('Complete Edition'));
        $this->assertTrue(
            new KnownNames([...$separated, ...$separated, ...$others])->haveSeparatorBefore('Complete Edition')
        );
        $this->assertFalse(
            new KnownNames([...$separated, ...$separated, ...$others, $others[0]])->haveSeparatorBefore('Complete Edition')
        );
    }

    public function testReadsTheNamesThatTheSiteShows(): void
    {
        $this->fixture->addGame('NPWR00001_00', ['name' => 'Anime RPG']);
        $this->fixture->addGame('NPWR00002_00', ['name' => 'Dinosaur RPG'], ['status' => 1]);
        $this->fixture->addGame('NPWR00003_00', ['name' => 'Anime Mmo'], ['status' => 2]);
        $this->fixture->addGame('NPWR00004_00', ['name' => 'Dinosaur Mmo'], ['status' => 2]);

        $names = KnownNames::fromDatabase($this->database);

        $this->assertSame('RPG', $names->findSpelling('RPG'));
        $this->assertSame(null, $names->findSpelling('MMO'));
    }
}
