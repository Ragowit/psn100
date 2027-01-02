<?php

declare(strict_types=1);

use PSN100\GameSearch;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameSearchTest extends MysqlTestCase
{
    private const array NAMES = [
        "Assassin's Creed II",
        'Big Trouble in Little Chimney',
        'Brainwashing Game TEKI・PAKI',
        'Brandish',
        'British Racing',
        'Cotton 100%',
        'Doctor Who: The Lonely Assassins',
        'Final Fantasy VII',
        'Final Fantasy VIII: Remastered',
        'God of War Ragnarök',
        'GWENT: The Witcher Card Game',
        'Hitman',
        'Hitman 2',
        'Hitman 3',
        'L.A. Noire',
        'LittleBigPlanet',
        "Marvel's Spider-Man 2",
        'Ragnarok Odyssey',
        'Ratchet & Clank',
        'Sand and Stone',
        'The Last of Us: Part II',
        'The Witcher 3: Wild Hunt',
        "Tony Hawk's Pro Skater 3+4",
        "Tony Hawk's Pro Skater 5",
        'Vampire Survivors',
        'Wipeout 2048',
        'X-Men',
        'XIII',
        '2048 Boys',
        'ザ・ニンジャ',
    ];

    public function testSignsAndSpacesDoNotMatter(): void
    {
        $this->addGames(self::NAMES);

        $this->assertFinds(["Marvel's Spider-Man 2"], 'spiderman', 'spider man', 'Spider-Man', 'marvel spiderman 2');
        $this->assertFinds(['LittleBigPlanet'], 'littlebigplanet');
        $this->assertFinds(['LittleBigPlanet', 'Big Trouble in Little Chimney'], 'little big planet');
        $this->assertFinds(["Assassin's Creed II", 'Doctor Who: The Lonely Assassins'], 'assassins creed');
        $this->assertFinds(["Assassin's Creed II"], "assassin's creed", 'assassin´s-creed');
        $this->assertFinds(['L.A. Noire'], 'la noire', 'lanoire', 'L. A. Noire!');
        $this->assertFinds(['Brainwashing Game TEKI・PAKI'], 'tekipaki', 'teki paki');
        $this->assertFinds(['X-Men'], 'xmen', 'x-men', 'x men');
        $this->assertFinds(['ザ・ニンジャ'], 'ザニンジャ', 'ザ・ニンジャ');
    }

    public function testTheWordAndIsTheSameAsItsSign(): void
    {
        $this->addGames(self::NAMES);

        $this->assertFinds(['Ratchet & Clank'], 'RATCHET AND CLANK', 'Ratchet & Clank', 'ratchet clank', 'ratchetclank');
        $this->assertFinds(['Sand and Stone'], 'sand & stone', 'sand and stone', 'sand stone');
        $this->assertFinds(['Brandish'], 'brandish');
    }

    public function testNumbersCanBeWrittenInBothWays(): void
    {
        $this->addGames(self::NAMES);

        $this->assertFinds(["Assassin's Creed II", 'Doctor Who: The Lonely Assassins'], 'assassins creed 2');
        $this->assertFinds(['Final Fantasy VII', 'Final Fantasy VIII: Remastered'], 'final fantasy 7', 'Final Fantasy vii');
        $this->assertFinds(['Hitman 3', 'Hitman', 'Hitman 2'], 'hitman 3', 'hitman III');
        $this->assertFinds(['Hitman', 'Hitman 2', 'Hitman 3'], 'hitman 4');
        $this->assertFinds(['The Last of Us: Part II'], 'last of us 2', 'the last of us part ii');
        $this->assertFinds(['XIII'], '13', 'xiii');
    }

    public function testANumberAloneIsNotEnoughToFindAnotherGame(): void
    {
        $this->addGames(self::NAMES);

        $this->assertFinds(['The Witcher 3: Wild Hunt', 'GWENT: The Witcher Card Game'], 'witcher 3');
        $this->assertFinds(['Wipeout 2048'], 'wipeout 2048', 'wipeout 2097');
        $this->assertFinds(['2048 Boys', 'Wipeout 2048'], '2048');
        $this->assertFinds(['Vampire Survivors'], 'vampire diaries');
    }

    public function testLettersWithAndWithoutAccentsAreTheSame(): void
    {
        $this->addGames(self::NAMES);

        $this->assertFinds(['Ragnarok Odyssey', 'God of War Ragnarök'], 'ragnarok', 'RAGNARÖK');
        $this->assertFinds(['God of War Ragnarök'], 'godofwarragnarok', 'godofwarragnarök');
    }

    public function testShortTextsAreLookedForAsTheyAreWritten(): void
    {
        $this->addGames([
            'Arcade Archives: Konami GT',
            'Big Tournament Golf',
            'GTI Club+',
            'Haunting Tales',
            'Cotton 100%',
            'Under_Score',
            'D&D',
        ]);

        $this->assertFinds(['GTI Club+', 'Arcade Archives: Konami GT'], 'gt');
        $this->assertFinds(['Cotton 100%'], '100%', '%');
        $this->assertFinds(['Under_Score'], '_');
        $this->assertFinds(['GTI Club+'], '+');
        $this->assertFinds(['D&D'], 'd&d', '&');
        $this->assertFinds([], 'gta', 'd d', '100_', '\\');
    }

    public function testTheBestMatchesComeFirst(): void
    {
        $this->addGames([
            'Blue Fire',
            'Days of Doom',
            'Doom',
            'Doom 3',
            'Doom + Doom II',
            'Doom: The Dark Ages',
            'Doomsday Hunters',
            'The Age of Doom',
            "Dark Doom's Age",
        ]);

        $this->assertFinds(
            [
                'Doom',
                // They begin with the word, and the first one has it twice.
                'Doom + Doom II',
                'Doom 3',
                'Doom: The Dark Ages',
                'Doomsday Hunters',
                // They have it somewhere else.
                "Dark Doom's Age",
                'Days of Doom',
                'The Age of Doom',
            ],
            'doom'
        );
        $this->assertFinds(
            [
                // All the words in the same order, and then some of them.
                'Doom: The Dark Ages',
                "Dark Doom's Age",
                'The Age of Doom',
                'Doom + Doom II',
                'Days of Doom',
                'Doom',
                'Doom 3',
            ],
            'doom dark age'
        );
    }

    public function testWithoutATextEveryGameIsFound(): void
    {
        $this->addGames(['Doom', 'Blue Fire']);

        $this->assertFinds(['Blue Fire', 'Doom'], '');
    }

    public function testAVeryLongTextFindsNothing(): void
    {
        $this->addGames(['Doom']);

        $this->assertFinds([], str_repeat('doom', 2000), str_repeat('d ', 4000));
    }

    /**
     * @param list<string> $names
     */
    private function addGames(array $names): void
    {
        foreach ($names as $index => $name) {
            $this->fixture->addGame(sprintf('NPWR%05d_00', $index), ['name' => $name]);
        }
    }

    /**
     * @param list<string> $names in the order that a list shows them
     */
    private function assertFinds(array $names, string ...$texts): void
    {
        foreach ($texts as $text) {
            $search = new GameSearch($text);
            $list = $this->database->prepare(
                "SELECT tt.name FROM trophy_title tt WHERE {$search->condition} ORDER BY {$search->order}, tt.name"
            );
            $search->bind($list);
            $list->execute();
            $this->assertSame($names, $list->fetchAll(PDO::FETCH_COLUMN), "For \"{$text}\".");

            $count = $this->database->prepare("SELECT COUNT(*) FROM trophy_title tt WHERE {$search->condition}");
            $search->bind($count);
            $count->execute();
            $this->assertSame(count($names), (int) $count->fetchColumn(), "For \"{$text}\".");
        }
    }
}
