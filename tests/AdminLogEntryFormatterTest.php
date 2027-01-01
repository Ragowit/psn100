<?php

declare(strict_types=1);

use PSN100\Admin\LogEntryFormatter;

require_once __DIR__ . '/MysqlTestCase.php';

final class AdminLogEntryFormatterTest extends MysqlTestCase
{
    public function testLinksTheGameOfANewHistoryEntry(): void
    {
        $this->addGame(42, 'NPWR00042_00', 'Example Game');

        $this->assertFormatted(
            'Recorded new trophy_title_history entry 123 for trophy_title.id '
                . '<a href="/game-history/42-example-game">42</a>',
            'Recorded new trophy_title_history entry 123 for trophy_title.id 42'
        );
    }

    public function testLinksTheGameAndTheGroupThatAreUpdated(): void
    {
        $this->addGame(59688, 'NPWR47160_00', 'Food Truck Kingdom');
        $this->addGame(7777, 'NPWR53360_00', 'Cazzarion: Shellfish Frenzy');
        $link = '/game/59688-food-truck-kingdom';
        $otherLink = '/game/7777-cazzarion-shellfish-frenzy';

        foreach (['SET VERSION', 'New trophies added'] as $change) {
            $this->assertFormatted(
                "{$change} for Food Truck Kingdom. <a href=\"{$link}\">NPWR47160_00</a>, "
                    . "<a href=\"{$link}#default\">default</a>, Food Truck Kingdom",
                "{$change} for Food Truck Kingdom. NPWR47160_00, default, Food Truck Kingdom"
            );
            $this->assertFormatted(
                "{$change} for Cazzarion: Shellfish Frenzy . <a href=\"{$otherLink}\">NPWR53360_00</a>, "
                    . "<a href=\"{$otherLink}#001\">001</a>, Cazzarion: Shellfish Frenzy",
                "{$change} for Cazzarion: Shellfish Frenzy . NPWR53360_00, 001, Cazzarion: Shellfish Frenzy"
            );
        }
    }

    public function testLinksThePlayerThatSonyHasIssuesWith(): void
    {
        $this->assertFormatted(
            'Sony issues with <a href="/player/ExampleUser">ExampleUser</a> (123456789).',
            'Sony issues with ExampleUser (123456789).'
        );
    }

    public function testEscapesEverythingElse(): void
    {
        $this->assertFormatted('Unknown &lt;log&gt; entry', 'Unknown <log> entry');
        $this->assertFormatted(
            'SET VERSION for &lt;b&gt;. NPWR00001_00, default, A deleted game',
            'SET VERSION for <b>. NPWR00001_00, default, A deleted game'
        );
        $this->assertFormatted(
            'Recorded new trophy_title_history entry 1 for trophy_title.id 999',
            'Recorded new trophy_title_history entry 1 for trophy_title.id 999'
        );
    }

    private function addGame(int $id, string $npCommunicationId, string $name): void
    {
        $this->fixture->addGame($npCommunicationId, ['id' => $id, 'name' => $name]);
    }

    private function assertFormatted(string $expected, string $message): void
    {
        $this->assertSame($expected, new LogEntryFormatter($this->database)->format($message));
    }
}
