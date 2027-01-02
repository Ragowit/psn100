<?php

declare(strict_types=1);

use PSN100\GameName\GameNameFormatter;
use PSN100\GameName\KnownNames;

require_once __DIR__ . '/TestCase.php';

/**
 * Nearly all of the names are real ones, from Sony or IGDB.
 */
final class GameNameFormatterTest extends TestCase
{
    private const array KNOWN_NAMES = [
        'Anime RPG: Isekai Journey',
        'Arcade Archives: Galaga',
        'Arcade Archives: The Astyanax',
        'Arcade Archives 2: Air Combat 22',
        'Arcade Archives 2: Ridge Racer',
        'C.A.R.D.S. RPG: The Misty Battlefield',
        'Chronicles of Albian 2: The Wizbury School of Magic - Collector\'s Edition',
        'Crysis: Remastered',
        'Crysis: Warhead',
        'Gourmania 3: Zoo Zoom - Collector\'s Edition',
        'Hot Wheels: Infinite Rush',
        'Hot Wheels: Monster Trucks - Stunt Mayhem',
        'Moe Waifu H: Fantasy',
        'Moe Waifu H: Push-Box',
        'Moe Waifu H 2: Fantasy',
        'New Yankee 9: The Evil Spellbook - Collector\'s Edition',
    ];

    public function testRemovesTheWordsAboutATrophySet(): void
    {
        $this->assertFormats([
            ' Trophy Set - Ratchet & Clank™ Trophy Set. ' => 'Ratchet & Clank',
            'Trophyset: Horizon Forbidden West' => 'Horizon Forbidden West',
            'TROPHY SET FOR FORTNITE' => 'Fortnite',
            'Trophies for Little Strays' => 'Little Strays',
            'Trophy set of Whispers of Brokenwood' => 'Whispers of Brokenwood',
            'The trophy set of ELEA' => 'Elea',
            'The trophy collection of SUNSOFT is Back!' => 'Sunsoft Is Back!',
            'Trophy Better Mart' => 'Better Mart',
            'Fortnite Trophyset' => 'Fortnite',
            'Croc\'s Dynamite Blast Trophys' => 'Croc\'s Dynamite Blast',
            'Ghost Sweeper all Trophies.' => 'Ghost Sweeper',
            'White Box Quiz - The Trophies' => 'White Box Quiz',
            'The Unexpected Quest Trophy Pack' => 'The Unexpected Quest',
            'Marfusha Trophy List' => 'Marfusha',
            'Alt Girl Trophy Group' => 'Alt Girl',
            'Runbow Trophy Collection' => 'Runbow',
            'Outpath_TrophySet' => 'Outpath',
            'GreedlandTrophies' => 'Greedland',
            'Star99Trophies' => 'Star99',
            'Momento : Trophies' => 'Momento',
            'Journey – Collector\'s Edition Trophies' => 'Journey: Collector\'s Edition',
            '風雨来記3トロフィーセット' => '風雨来記3',
            'クロガネ回姫譚 トロフィー' => 'クロガネ回姫譚',
            'バレットガールズ２のトロフィー' => 'バレットガールズ2',
            'CHAOS CODE -NEW SIGN OF CATASTROPHE-' => 'Chaos Code: New Sign of Catastrophe',
            'Kitten Catastrophy' => 'Kitten Catastrophy',
            'Trophy Set' => 'Trophy Set',
            'Trophies' => 'Trophies',
            '   ' => '',
        ]);
    }

    public function testRemovesThePlatformAtTheEnd(): void
    {
        $this->assertFormats([
            'Hero Making Tycoon PS5' => 'Hero Making Tycoon',
            'Mafia: Definitive Edition for PS5®' => 'Mafia: Definitive Edition',
            'Leena (PS4)' => 'Leena',
            'Leena (PS Vita)' => 'Leena',
            'MLB® 13 The Show™ (VITA)' => 'MLB 13 the Show',
            'Suikaiju PS5 ASIA Trophies' => 'Suikaiju',
            'Boxed Beasts PS5 NA Trophies' => 'Boxed Beasts',
            'X-Force Genesis PS5 Edition' => 'X-Force Genesis PS5 Edition',
        ]);
    }

    public function testRemovesADotAtTheEndUnlessItBelongsToTheWord(): void
    {
        $this->assertFormats([
            'TCG CARD MARKET SIMULATOR.' => 'Tcg Card Market Simulator',
            'Night Disco.' => 'Night Disco',
            'Loaders, Inc.' => 'Loaders, Inc.',
            'Deep Sea Delivery & Co.' => 'Deep Sea Delivery & Co.',
            'Wanted Corp.' => 'Wanted Corp.',
            'Evil Toys Ltd.' => 'Evil Toys Ltd.',
            'Super Dungeon Bros.' => 'Super Dungeon Bros.',
            'Guts \'n Grunts Jr.' => 'Guts \'n Grunts Jr.',
            'Guts \'n Grunts Sr.' => 'Guts \'n Grunts Sr.',
            'E.S.D.E.' => 'E.S.D.E.',
        ]);
    }

    public function testUsesPlainCharacters(): void
    {
        $this->assertFormats([
            'Just Dance® 2017' => 'Just Dance 2017',
            '©Example Game' => 'Example Game',
            'Chack’n Pop' => 'Chack\'n Pop',
            'Dog`s Donuts' => 'Dog\'s Donuts',
            'Santa´s Gifts Load' => 'Santa\'s Gifts Load',
            '‘Ars Regia’' => '\'Ars Regia\'',
            '“Cats Hidden” in Paris' => '"Cats Hidden" in Paris',
            'Oh Demon – Overhead Micro Game' => 'Oh Demon: Overhead Micro Game',
            'Example Game — Extra' => 'Example Game: Extra',
            '忍び、恋うつつ ― 万花彩絵巻 ―' => '忍び、恋うつつ: 万花彩絵巻',
            'KLAP!! ～Kind Love And Punish～' => 'Klap!!: Kind Love and Punish',
            'Example Game 〜Extra〜' => 'Example Game: Extra',
            'FINAL FANTASY Ⅻ' => 'Final Fantasy XII',
            'ドラゴンクエストⅢ' => 'ドラゴンクエストIII',
            'ＥＸＡＭＰＬＥ　２' => 'Example 2',
            'I see… a game' => 'I See... A Game',
        ]);
    }

    public function testASeparatorIsAColonAndThenAHyphen(): void
    {
        $this->assertFormats([
            'Bus Simulator : World Tour' => 'Bus Simulator: World Tour',
            'Marvel\'s Spider-Man - Miles Morales' => 'Marvel\'s Spider-Man: Miles Morales',
            'Game -Title-' => 'Game: Title',
            'Game : Title-Test' => 'Game: Title-Test',
            'Game : Title- Test' => 'Game: Title - Test',
            'Game - Title: Test' => 'Game: Title - Test',
            'Pathfinder: Kingmaker: Definitive Edition' => 'Pathfinder: Kingmaker - Definitive Edition',
            'The Witcher 3: Wild Hunt - Heart of Stone' => 'The Witcher 3: Wild Hunt - Heart of Stone',
            'Resident Evil: Revelations 2 - Extra Episode 2 - Little Miss'
                => 'Resident Evil: Revelations 2 - Extra Episode 2: Little Miss',
            'Game ~ Title' => 'Game: Title',
            'Cafe 0 ~The Sleeping Beast~ Trophies' => 'Cafe 0: The Sleeping Beast',
        ]);
    }

    public function testASeriesIsFollowedByASeparatorWhenTheOtherNamesHaveOne(): void
    {
        $this->assertFormats([
            'Arcade Archives Chack\'n Pop' => 'Arcade Archives: Chack\'n Pop',
            'arcade archives 2 raiden fighters' => 'Arcade Archives 2: Raiden Fighters',
            'Arcade Archives 2 XX MISSION' => 'Arcade Archives 2: XX Mission',
            'Arcade Archives Ninja Gaiden II: The Dark Sword of Chaos'
                => 'Arcade Archives: Ninja Gaiden II - The Dark Sword of Chaos',
            'Arcade Archives: Ace Driver' => 'Arcade Archives: Ace Driver',
            'Arcade Archives - Ace Driver' => 'Arcade Archives: Ace Driver',
            'Hot Wheels Let\'s Race: Ultimate Speed' => 'Hot Wheels: Let\'s Race - Ultimate Speed',
            'Hot Wheels 2: Rush' => 'Hot Wheels 2: Rush',
            'Hot Wheels IV: Rush' => 'Hot Wheels IV: Rush',
            'Hot Wheels & Friends' => 'Hot Wheels & Friends',
            'Hot Wheels + Friends' => 'Hot Wheels + Friends',
            'Hot Wheels and Friends' => 'Hot Wheels and Friends',
            'Hot Wheels x Barbie' => 'Hot Wheels x Barbie',
            'Hot Wheels' => 'Hot Wheels',
            'Crysis Two' => 'Crysis Two',
            'Moe Waifu H Casual' => 'Moe Waifu H: Casual',
            'Anime Girls' => 'Anime Girls',
        ]);
    }

    public function testAnEditionFollowsASeparatorWhenTheOtherNamesHaveOne(): void
    {
        $this->assertFormats([
            'Nightshade Mysteries: Eternal Moon Collector\'s Edition'
                => 'Nightshade Mysteries: Eternal Moon - Collector\'s Edition',
            'Cubesc Collector\'s Edition' => 'Cubesc: Collector\'s Edition',
            'Cubesc: Collector\'s Edition' => 'Cubesc: Collector\'s Edition',
            'Cubesc: The Collector\'s Edition' => 'Cubesc: The Collector\'s Edition',
            'Collector\'s Edition' => 'Collector\'s Edition',
            'Cubesc Complete Edition' => 'Cubesc Complete Edition',
            'Shrek 2 Remastered' => 'Shrek 2: Remastered',
            'Shrek 2: Remastered' => 'Shrek 2: Remastered',
            'Remastered' => 'Remastered',
        ]);
    }

    public function testWritesInTitleCase(): void
    {
        $this->assertFormats([
            'return of the jedi and the sith' => 'Return of the Jedi and the Sith',
            'WHAT ARE YOU WAITING FOR' => 'What Are You Waiting For',
            'OUT OF THE BLUE: A GAME' => 'Out of the Blue: A Game',
            'LIFE GOES ON: DONE TO DEATH' => 'Life Goes On: Done to Death',
            'HEY! THE GAME VS. THE MAN' => 'Hey! The Game vs. The Man',
            'WHO? THE MAN' => 'Who? The Man',
            'GAME (THE SECOND)' => 'Game (the Second)',
            'PAC-MAN AND KNOCK-KNOCK' => 'Pac-Man and Knock-Knock',
            'Re-Volt and Wake-up Club' => 'Re-Volt and Wake-up Club',
            'ROCKY II AND III' => 'Rocky II and III',
            'THE 1ST, 2ND, 3RD AND 20TH CENTURY' => 'The 1st, 2nd, 3rd and 20th Century',
            'ROUTE 66B' => 'Route 66B',
            'SURV1V3' => 'SURV1V3',
            'I&II' => 'I&II',
            'R&B AND P.T. 2' => 'R&B and P.T. 2',
            'TX-1 AND F-117A' => 'TX-1 and F-117A',
            'KijutsuRider eXcise' => 'KijutsuRider eXcise',
            'JETS \'N\' GUNS' => 'Jets \'N\' Guns',
            'Guts \'n Grunts' => 'Guts \'n Grunts',
            'GAME A' => 'Game A',
            'SILENT HILL f' => 'Silent Hill f',
            'Naruto x Boruto' => 'Naruto x Boruto',
            'éclair' => 'Éclair',
        ]);
    }

    public function testASmallWordIsInLowerCaseInTheMiddle(): void
    {
        $this->assertSame(
            'X a an the and but or nor for as at by in of on per to via off vs X',
            $this->format('X A An The And But Or Nor For As At By In Of On Per To Via Off Vs X')
        );
    }

    public function testAWordInCapitalsIsSpelledAsInTheOtherNames(): void
    {
        $this->assertFormats([
            'DINOSAUR RPG' => 'Dinosaur RPG',
            'DINOSAUR UFO' => 'Dinosaur Ufo',
            'DINOSAUR SWAT' => 'Dinosaur Swat',
            'Dinosaur UFO: BUS SWAT' => 'Dinosaur UFO: Bus Swat',
            'Dinosaur SWAT' => 'Dinosaur Swat',
        ]);
    }

    public function testKeepsTheCapitalsOfAWordWithEastAsianLetters(): void
    {
        $this->assertFormats([
            '戦国BASARA HD VERSION' => '戦国BASARA Hd Version',
            'サマータイムレンダ ANOTHER' => 'サマータイムレンダ Another',
            'ひらがなDE' => 'ひらがなDE',
            '한국DX' => '한국DX',
        ]);
    }

    public function testAdoptsTheNameOnIgdb(): void
    {
        $formatter = $this->createFormatter();

        foreach (
            [
                ['Vampire the Masquerade Swansong', 'Vampire: The Masquerade – Swansong',
                    'Vampire: The Masquerade - Swansong'],
                ['Star Wars Episode I', 'Star Wars: Episode I: Racer', 'Star Wars Episode I'],
                ['Console Archives: Ninja Gaiden II', 'Console Archives - Ninja Gaiden II',
                    'Console Archives: Ninja Gaiden II'],
                ['Robocop: Rogue City', 'RoboCop: Rogue City', 'RoboCop: Rogue City'],
                ['SOCOM 4: U.S. Navy Seals', 'SOCOM 4 : U.S. Navy SEALs', 'SOCOM 4: U.S. Navy SEALs'],
                ['POWGI Words', 'Powgi Words', 'Powgi Words'],
                ['Knights and Guns', 'Knights & Guns', 'Knights & Guns'],
                ['Captain Toonhead vs the Punks From Space', 'Captain ToonHead vs. The Punks from Space',
                    'Captain ToonHead vs. The Punks From Space'],
                ['Shred: Remastered', 'Shred Remastered', 'Shred: Remastered'],
                ['Biohazard 4', 'Resident Evil 4', 'Biohazard 4'],
                ['ユグドラ・キングダム', 'Yggdra  Kingdom', 'Yggdra Kingdom'],
                ['その日の獣には、', 'Sono Hi no Kemono ni ha', 'Sono Hi no Kemono ni ha'],
                ['ドラゴンスピリット 新たなる伝説', 'Dragon Spirit : The New Legend : THE END',
                    'Dragon Spirit: The New Legend - THE END'],
                ['宇宙机器人', 'Astro Bot', 'Astro Bot'],
                ['한국', 'Korea™', 'Korea'],
                ['ひらがな', 'Hiragana', 'Hiragana'],
            ] as [$name, $igdbName, $expected]
        ) {
            $this->assertSame([$name => $expected], [$name => $formatter->adoptIgdbName($name, $igdbName)]);
        }
    }

    public function testAnyLineBreakBecomesASpace(): void
    {
        foreach (["\n", "\r\n", "\r", " \n ", "\n\n", "\t", "\u{0B}", "\u{85}", "\u{2028}", "\u{2029}"] as $lineBreak) {
            $this->assertSame(
                'Horizon: Forbidden West',
                $this->format("Trophy{$lineBreak}Set - Horizon:{$lineBreak}Forbidden{$lineBreak}West{$lineBreak}"),
                bin2hex($lineBreak)
            );
        }
    }

    /**
     * @param array<string, string> $names what the site writes, by Sony's name
     */
    private function assertFormats(array $names): void
    {
        foreach ($names as $name => $expected) {
            $this->assertSame([$name => $expected], [$name => $this->format($name)]);
        }
    }

    private function format(string $name): string
    {
        return $this->createFormatter()->format($name);
    }

    private function createFormatter(): GameNameFormatter
    {
        return new GameNameFormatter(new KnownNames(self::KNOWN_NAMES));
    }
}
