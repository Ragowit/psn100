<?php

declare(strict_types=1);

use PSN100\Admin\LogMessageRenderer;

require_once __DIR__ . '/MysqlTestCase.php';

final class LogMessageRendererTest extends MysqlTestCase
{
    public function testLinksWhatTheMessagesMention(): void
    {
        $this->fixture->addGame('NPWR47160_00', ['id' => 59688]);
        $this->fixture->addGame('MERGE_050001', ['id' => 60001]);
        $ps5 = '<a href="/game/59688">NPWR47160_00</a>';
        $merged = '<a href="/game/60001">MERGE_050001</a>';
        $player = '<a href="/player/caro3c-gabber9">caro3c-gabber9</a>';
        $expected = [
            'SET VERSION for Cazzarion: Shellfish Frenzy . NPWR47160_00, 001, Another group' =>
                "SET VERSION for Cazzarion: Shellfish Frenzy . {$ps5}, <a href=\"/game/59688#001\">001</a>, Another group",
            'New trophies added for Food Truck Kingdom. MERGE_050001, default, Food Truck Kingdom' =>
                "New trophies added for Food Truck Kingdom. {$merged}, <a href=\"/game/60001#default\">default</a>, "
                    . 'Food Truck Kingdom',
            'Recorded new trophy_title_history entry 123 for trophy_title.id 42' =>
                'Recorded new trophy_title_history entry 123 for trophy_title.id <a href="/game-history/42">42</a>',
            'Game (NPWR47160_00) was not merged automatically with MERGE_050001. They have the same trophies.' =>
                "Game ({$ps5}) was not merged automatically with {$merged}. They have the same trophies.",
            'Game (NPWR47160_00) was merged automatically into the game with id 60001. "Gold" (trophy 7) couldn\'t be merged.' =>
                "Game ({$ps5}) was merged automatically into the game with id <a href=\"/game/60001\">60001</a>. "
                    . '&quot;Gold&quot; (trophy <a href="/trophy/7">7</a>) couldn&#039;t be merged.',
            'Cheat detection: unflagged caro3c-gabber9 (8982354720274779799), rule #3 (Food Truck) was turned off.' =>
                "Cheat detection: unflagged {$player} (8982354720274779799), rule #3 (Food Truck) was turned off.",
            'Failed to scan caro3c-gabber9 because trophy title NPWR47160_00 still has an invalid last updated date.' =>
                "Failed to scan {$player} because trophy title {$ps5} still has an invalid last updated date.",
            'The trophy list of caro3c-gabber9 had data from Ragowit in the entry for NPWR47160_00. A new request' =>
                "The trophy list of {$player} had data from <a href=\"/player/Ragowit\">Ragowit</a> in the entry for {$ps5}. "
                    . 'A new request',
            'The scan of caro3c-gabber9 failed and starts over: Error in File.php:12: No answer' =>
                "The scan of {$player} failed and starts over: Error in File.php:12: No answer",
        ];

        $this->assertSame(
            array_values($expected),
            new LogMessageRenderer($this->database)->render(array_keys($expected))
        );
    }

    public function testEscapesAndLeavesEverythingElse(): void
    {
        $messages = [
            'Unknown <log> entry & "more"' => 'Unknown &lt;log&gt; entry &amp; &quot;more&quot;',
            'SET VERSION for <b>. NPWR00001_00, default, A deleted game' =>
                'SET VERSION for &lt;b&gt;. NPWR00001_00, default, A deleted game',
            'The scan of the next player failed and starts over: No answer' =>
                'The scan of the next player failed and starts over: No answer',
            'Could not delete private or missing player (8982354720274779799): No answer' =>
                'Could not delete private or missing player (8982354720274779799): No answer',
            'DAILY (rarity) failed, retrying in 5 s: No answer (File.php:12)' =>
                'DAILY (rarity) failed, retrying in 5 s: No answer (File.php:12)',
        ];

        $this->assertSame(
            array_values($messages),
            new LogMessageRenderer($this->database)->render(array_keys($messages))
        );
        $this->assertSame([], new LogMessageRenderer($this->database)->render([]));
    }
}
