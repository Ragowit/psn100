<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\GameSplitRequestHandler;
use PSN100\Merge\GameMerger;
use PSN100\Merge\MergeMethod;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/MergeTestCase.php';

final class GameSplitRequestHandlerTest extends MergeTestCase
{
    private const string PS3 = 'NPWR00003_00';

    public function testTakesAVersionOut(): void
    {
        $ps3 = $this->addGame(self::PS3, ['default' => ['First']]);
        $ps4 = $this->addGame(self::PS4, ['default' => ['First', 'Extra', 'Bonus']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->merge(['First', 'Extra', 'Bonus'], $ps3, $ps4, $ps5);

        $events = $this->handle(['task' => 'split', 'version' => " {$ps4} ", 'obsolete' => 'others']);

        $this->assertSame(['type' => 'progress', 'percent' => 5, 'message' => 'Taking the version out…'], $events[1]);
        $this->assertSame(
            [
                'type' => 'complete',
                'message' => "Game {$ps4} is taken out of game {$merged}. Game {$merged} is obsolete, and game {$ps4} "
                    . 'replaces it.',
                'notes' => ["Game {$merged} no longer has the trophies that only game {$ps4} had: Extra, Bonus."],
                'changes' => [],
            ],
            array_last($events)
        );
        $this->assertSame([3, null], $this->mergeStatus(self::MERGED));

        $this->assertSame(
            "Game {$ps3} is taken out of game {$merged}, which is deleted because game {$ps5} was its only other version."
                . " Game {$ps3} is obsolete, and game {$ps5} replaces it.",
            array_last($this->handle(['task' => 'split', 'version' => $ps3, 'obsolete' => 'version']))['message']
        );
    }

    public function testTakesAVersionOutWhenBothListsCount(): void
    {
        $ps3 = $this->addGame(self::PS3, ['default' => ['First']]);
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->merge(['First'], $ps3, $ps4, $ps5);

        $result = array_last($this->handle(['task' => 'split', 'version' => $ps4, 'obsolete' => 'none']));

        $this->assertSame(["Game {$ps4} is taken out of game {$merged}.", []], [$result['message'], $result['notes']]);
        $this->assertSame([0, 0], [$this->mergeStatus(self::PS4)[0], $this->mergeStatus(self::MERGED)[0]]);
    }

    public function testResetsAndDeletesAGame(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['First']]);
        $ps5 = $this->addGame(self::PS5, ['default' => ['First']]);
        $merged = $this->merge(['First'], $ps4);
        $this->change(
            'trophy_title_meta',
            ['status' => 3, 'obsolete_ids' => (string) $merged],
            ['np_communication_id' => self::PS5]
        );

        $result = array_last($this->handle(['task' => 'reset', 'game' => (string) $merged]));
        $this->assertSame(
            ["Game {$merged} is reset. Its versions are games of their own.", []],
            [$result['message'], $result['notes']]
        );

        $result = array_last($this->handle(['task' => 'delete', 'game' => (string) $merged]));
        $this->assertSame(
            [
                "Game {$merged} is deleted. Its versions are games of their own.",
                ["Game {$ps5} is obsolete, but has no replacement now."],
            ],
            [$result['message'], $result['notes']]
        );
        $this->assertSame([], $this->trophies(self::MERGED));
    }

    public function testTheAdminSeesWhatIsMissingOrWrong(): void
    {
        $split = ['task' => 'split', 'version' => '1', 'obsolete' => 'none'];
        $refusals = [
            ['There is nothing to do.', []],
            ['There is nothing to do.', ['task' => 'merge']],
            ['Fill in Version ID with a number.', [...$split, 'version' => '']],
            ['Choose what is obsolete afterwards.', [...$split, 'obsolete' => '']],
            ['Choose what is obsolete afterwards.', [...$split, 'obsolete' => 'both']],
            ['There is no game with id 1.', $split],
            ['Fill in Game ID with a number.', ['task' => 'reset', 'game' => '-1']],
            ['There is no game with id 1.', ['task' => 'reset', 'game' => '1']],
            ['Fill in Game ID with a number.', ['task' => 'delete', 'game' => ['1']]],
            ['There is no game with id 1.', ['task' => 'delete', 'game' => '1']],
        ];

        foreach ($refusals as [$message, $post]) {
            $this->assertSame(['type' => 'error', 'message' => $message], array_last($this->handle($post)));
        }

        $this->assertSame([], $this->changelog());
    }

    /**
     * @param list<string> $trophies
     */
    private function merge(array $trophies, int ...$versionIds): int
    {
        $merged = $this->addGame(self::MERGED, ['default' => $trophies]);

        foreach ($versionIds as $versionId) {
            new GameMerger($this->database)->merge($versionId, $merged, MergeMethod::Name);
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>> what the page receives
     */
    private function handle(array $post): array
    {
        return AdminTaskEvents::of(
            fn (AdminTaskStream $stream): AdminTaskResult => GameSplitRequestHandler::fromDatabase($this->database)
                ->handle(new AdminRequest('POST', $post), $stream)
        );
    }
}
