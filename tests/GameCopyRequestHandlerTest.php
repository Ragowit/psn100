<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\GameCopyRequestHandler;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/MergeTestCase.php';

final class GameCopyRequestHandlerTest extends MergeTestCase
{
    private const array TITLE = ['icon_url' => 'old.png', 'set_version' => '01.00'];
    private const array NEW_TITLE = ['icon_url' => 'new.png', 'set_version' => '01.01', 'detail' => 'New text.'];

    public function testTheAdminSeesEveryChange(): void
    {
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum', 'First']], self::TITLE);
        $ps5 = $this->addGame(
            self::PS5,
            ['default' => ['Platinum', ['name' => 'First', 'status' => 1], ['name' => 'Second', 'status' => 1]]],
            self::NEW_TITLE
        );
        $post = ['child' => (string) $ps5, 'parent' => (string) $merged];

        $events = $this->handle([...$post, 'copy_icon_url' => '1', 'copy_set_version' => '1']);

        $this->assertSame(
            ['type' => 'progress', 'percent' => 5, 'message' => 'Comparing the games…'],
            $events[1]
        );
        $result = array_last($events);
        $this->assertSame("Game {$ps5} is copied to game {$merged}.", $result['message']);
        $first = 'Trophy "First" (#1) in group "default" (default)';
        $second = 'Trophy "Second" (#2) in group "default" (default)';
        $this->assertSame(
            [
                ['Trophy Title', 'Detail', null, 'New text.'],
                ['Trophy Title', 'Icon', 'old.png', 'new.png'],
                ['Trophy Title', 'Set Version', '01.00', '01.01'],
                [$second, 'Name', null, 'Second'],
                [$first, 'Status', 'Obtainable', 'Unobtainable'],
                [$second, 'Status', null, 'Unobtainable'],
            ],
            array_values(array_filter(
                array_map(array_values(...), $result['changes']),
                static fn (array $change): bool => $change[0] !== $second || in_array($change[1], ['Name', 'Status'])
            ))
        );

        $this->assertSame(
            [
                'type' => 'complete',
                'message' => "Game {$merged} already has everything that game {$ps5} has.",
                'notes' => [],
                'changes' => [],
            ],
            array_last($this->handle([...$post, 'copy_icon_url' => '1', 'copy_set_version' => '1']))
        );
    }

    public function testTheIconAndTheSetVersionCanBeLeftOut(): void
    {
        $merged = $this->addGame(self::MERGED, ['default' => ['Platinum']], self::TITLE);
        $ps5 = $this->addGame(self::PS5, ['default' => ['Platinum']], self::NEW_TITLE);

        // A browser doesn't send the boxes that are not checked.
        $this->handle(['child' => (string) $ps5, 'parent' => (string) $merged]);

        $this->assertSame(
            ['New text.', 'old.png', '01.00'],
            $this->fixture->execute('SELECT detail, icon_url, set_version FROM trophy_title WHERE id = ?', [$merged])
                ->fetch(PDO::FETCH_NUM)
        );
    }

    public function testTheAdminSeesWhatIsMissingOrWrong(): void
    {
        $refusals = [
            ['Fill in Game Child ID with a number.', []],
            ['Fill in Game Parent ID with a number.', ['child' => '1', 'parent' => '']],
            ['There is no game with id 1.', ['child' => '1', 'parent' => '2']],
        ];

        foreach ($refusals as [$message, $post]) {
            $this->assertSame(['type' => 'error', 'message' => $message], array_last($this->handle($post)));
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>> what the page receives
     */
    private function handle(array $post): array
    {
        return AdminTaskEvents::of(
            fn (AdminTaskStream $stream): AdminTaskResult => GameCopyRequestHandler::fromDatabase($this->database)
                ->handle(new AdminRequest('POST', $post), $stream)
        );
    }
}
