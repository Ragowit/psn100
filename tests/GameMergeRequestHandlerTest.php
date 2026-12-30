<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\GameMergeRequestHandler;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/MergeTestCase.php';

final class GameMergeRequestHandlerTest extends MergeTestCase
{
    public function testMergesAGameWithTheChosenMethod(): void
    {
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First', 'Second']]);
        $ps4 = $this->addGame(self::PS4, ['default' => ['Second', 'Platinum', 'Third']]);
        $thirdId = $this->fixture->trophyId(self::PS4, 2);

        $events = $this->handle([
            'task' => 'merge',
            'child' => (string) $ps4,
            'parent' => " {$merged} ",
            'method' => 'name',
        ]);

        $this->assertSame(
            ['type' => 'progress', 'percent' => 5, 'message' => 'Matching trophies by name…'],
            $events[1]
        );
        $this->assertSame(
            [
                'type' => 'complete',
                'message' => "Game {$ps4} is merged into game {$merged}.",
                'notes' => ["\"Third\" (trophy {$thirdId}) couldn't be merged."],
                'changes' => [],
            ],
            array_last($events)
        );
        $this->assertSame([0 => 2, 1 => 0], $this->connections(self::PS4));
    }

    public function testMergesSingleTrophies(): void
    {
        $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']]);
        $this->addGame(self::PS4, ['default' => ['Platinum', 'Erster']]);
        $this->addGame(self::PS5, ['default' => ['Premier', 'Platinum']]);
        [$parentId, $ps4Id, $ps5Id] = [
            $this->fixture->trophyId(self::MERGED, 1),
            $this->fixture->trophyId(self::PS4, 1),
            $this->fixture->trophyId(self::PS5, 0),
        ];

        $events = $this->handle([
            'task' => 'connect',
            'trophyparent' => (string) $parentId,
            'trophychild' => "{$ps4Id}, {$ps5Id}",
        ]);

        $this->assertSame(
            "Trophy {$ps4Id}, {$ps5Id} is merged into trophy {$parentId}.",
            array_last($events)['message']
        );
        $this->assertSame([[1 => 1], [0 => 1]], [$this->connections(self::PS4), $this->connections(self::PS5)]);
    }

    public function testClonesAGameAndMergesItIntoTheClone(): void
    {
        $ps4 = $this->addGame(self::PS4, ['default' => ['Platinum', 'First', 'First']]);
        $this->play(self::PS4, '7', [2 => '2024-01-01 00:00:00'], '2024-01-01 00:00:00');

        $events = $this->handle(['task' => 'clone', 'clone' => (string) $ps4]);

        $cloneId = $this->fixture->fetchValue('SELECT MAX(id) FROM trophy_title');
        $this->assertSame(
            [
                'type' => 'complete',
                'message' => "Game {$ps4} is cloned, and merged into the new game, which has id {$cloneId}.",
                'notes' => [],
                'changes' => [],
            ],
            array_last($events)
        );
        $this->assertSame([0 => 0, 1 => 1, 2 => 2], $this->connections(self::PS4));
        $this->assertSame(
            [2 => ['2024-01-01 00:00:00', null, 1]],
            $this->fixture->fetchTrophies(sprintf('MERGE_%06d', $cloneId), '7')
        );
        $this->assertSame([['GAME_CLONE', $ps4, $cloneId], ['GAME_MERGE', $ps4, $cloneId]], $this->changelog());
    }

    public function testTheAdminSeesWhatIsMissingOrWrong(): void
    {
        $merge = ['task' => 'merge', 'child' => '1', 'parent' => '2', 'method' => 'order'];
        $connect = ['task' => 'connect', 'trophyparent' => '1', 'trophychild' => '2'];
        $wrongChildren = 'Trophy Child ID has to be one or more numbers with commas between.';
        $refusals = [
            ['There is nothing to do.', []],
            ['There is nothing to do.', ['task' => 'delete']],
            ['Fill in Game Child ID with a number.', [...$merge, 'child' => '']],
            ['Fill in Game Parent ID with a number.', [...$merge, 'parent' => '1 or 2']],
            ['Choose a method.', [...$merge, 'method' => 'guess']],
            ['There is no game with id 1.', $merge],
            ['Fill in Trophy Parent ID with a number.', [...$connect, 'trophyparent' => ['1']]],
            ['Fill in Trophy Child ID.', [...$connect, 'trophychild' => ' , ']],
            [$wrongChildren, [...$connect, 'trophychild' => '2, three']],
            [$wrongChildren, [...$connect, 'trophychild' => '-2']],
            ['There is no trophy with id 1.', $connect],
            ['Fill in Clone Game ID with a number.', ['task' => 'clone', 'clone' => '0']],
        ];

        foreach ($refusals as [$message, $post]) {
            $this->assertSame(['type' => 'error', 'message' => $message], array_last($this->handle($post)));
        }

        $this->assertSame([], $this->changelog());
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>> what the page receives
     */
    private function handle(array $post): array
    {
        return AdminTaskEvents::of(
            fn (AdminTaskStream $stream): AdminTaskResult => GameMergeRequestHandler::fromDatabase($this->database)
                ->handle(new AdminRequest('POST', $post), $stream)
        );
    }
}
