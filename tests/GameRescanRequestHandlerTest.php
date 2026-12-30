<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\GameRescanRequestHandler;
use PSN100\Admin\GameRescanService;
use PSN100\Catalog\TitleFetcher;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/CatalogTestCase.php';

final class GameRescanRequestHandlerTest extends CatalogTestCase
{
    public function testTheAdminSeesHowFarItHasComeAndEveryChange(): void
    {
        $sony = new PsnTitleFixture();
        $this->save($sony);
        $sony->groups['trophyTitleDetail'] = 'Another text, "quoted" and with ö.';
        $gameId = $this->fixture->fetchValue('SELECT id FROM trophy_title');

        $events = $this->handle(['game' => " {$gameId} "], $sony);

        $this->assertSame(
            ['type' => 'progress', 'percent' => 5, 'message' => 'Signing in to two worker accounts…'],
            $events[1]
        );
        $this->assertSame(
            ['type' => 'progress', 'percent' => 70, 'message' => 'Recalculating player statistics…'],
            $events[count($events) - 2]
        );
        $this->assertSame(
            [
                'type' => 'complete',
                'message' => "Game {$gameId} is rescanned.",
                'notes' => [],
                'changes' => [[
                    'context' => 'Trophy Title',
                    'field' => 'Detail',
                    'previous' => 'A game for the tests.',
                    'current' => 'Another text, "quoted" and with ö.',
                ]],
            ],
            array_last($events)
        );
    }

    public function testTheAdminSeesWhyAGameWasNotRescanned(): void
    {
        $refusals = [
            ['Unable to find the specified game.', ['game' => '999999']],
            ['Fill in Game ID with a number.', []],
            ['Fill in Game ID with a number.', ['game' => '1 or 2']],
            ['Fill in Game ID with a number.', ['game' => ['1']]],
        ];

        foreach ($refusals as [$message, $post]) {
            $this->assertSame(['type' => 'error', 'message' => $message], array_last($this->handle($post)));
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>> what the page receives
     */
    private function handle(array $post, PsnTitleFixture $sony = new PsnTitleFixture()): array
    {
        $handler = new GameRescanRequestHandler(new GameRescanService(
            $this->database,
            static fn (): array => [PsnTitleFixture::client($sony), PsnTitleFixture::client($sony)],
            new TitleFetcher(),
            $this->createUpdater($this->database),
        ));

        return AdminTaskEvents::of(
            static fn (AdminTaskStream $stream): AdminTaskResult => $handler->handle(
                new AdminRequest('POST', $post),
                $stream
            )
        );
    }
}
