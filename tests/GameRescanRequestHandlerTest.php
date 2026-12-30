<?php

declare(strict_types=1);

require_once __DIR__ . '/CatalogTestCase.php';

/**
 * The answer is sent piece by piece and never waits in an output buffer, so it is read from another process.
 */
final class GameRescanRequestHandlerTest extends CatalogTestCase
{
    /** Sony has the title but none of its pictures, so that no files are written. */
    private const string SCRIPT = <<<'PHP'
        use PSN100\Admin\GameRescanRequestHandler;
        use PSN100\Admin\GameRescanService;
        use PSN100\Catalog\CatalogUpdater;
        use PSN100\Catalog\TitleFetcher;
        use PSN100\Image\ImageDownloader;
        use PSN100\PlayStation\PsnHttpResponse;

        [, $tests, $databaseName, $server, $post, $answers] = $argv;
        require $tests . '/../wwwroot/autoload.php';
        require $tests . '/PsnTitleFixture.php';
        $database = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST'), $databaseName),
            getenv('DB_USER'),
            getenv('DB_PASSWORD')
        );
        $sony = new PsnTitleFixture();
        [$sony->groups, $sony->trophies] = json_decode($answers, true);
        $pictures = new FakePsnHttpTransport(array_fill(0, 10, new PsnHttpResponse(404, [], '')));
        new GameRescanRequestHandler(new GameRescanService(
            $database,
            static fn (): array => [PsnTitleFixture::client($sony), PsnTitleFixture::client($sony)],
            new TitleFetcher(),
            CatalogUpdater::fromDatabase($database, static fn () => null, new ImageDownloader($pictures)),
        ))->handleRequest(json_decode($post, true), json_decode($server, true));
        PHP;

    public function testTheAdminSeesHowFarItHasComeAndEveryChange(): void
    {
        $sony = new PsnTitleFixture();
        foreach (['title', 'group-default', 'trophy-0', 'trophy-1'] as $icon) {
            $this->pictureServer->contents[$sony->iconUrl($icon)] = null;
        }
        $this->save($sony);
        $sony->groups['trophyTitleDetail'] = 'Another text, "quoted" and with ö.';
        $gameId = $this->fixture->fetchValue('SELECT id FROM trophy_title');

        $events = $this->handle(['game' => " {$gameId} "], $sony);

        $this->assertSame(['type' => 'progress', 'progress' => 0, 'message' => 'Preparing rescan…'], $events[0]);
        $this->assertSame(
            ['type' => 'progress', 'progress' => 70, 'message' => 'Recalculating player statistics…'],
            $events[count($events) - 2]
        );
        $this->assertSame(
            [
                'type' => 'complete',
                'success' => true,
                'progress' => 100,
                'message' => "Game {$gameId} has been rescanned.",
                'differences' => [[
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
        $error = ['type' => 'error', 'success' => false, 'progress' => 100];

        $this->assertSame(
            [...$error, 'error' => 'Unable to find the specified game.'],
            array_last($this->handle(['game' => '999999']))
        );

        foreach ([[], ['game' => ''], ['game' => '1 or 2'], ['game' => ['1']]] as $post) {
            $this->assertSame(
                [['success' => false, 'error' => 'Please provide a valid game id.']],
                $this->handle($post)
            );
        }

        $this->assertSame(
            [['success' => false, 'error' => 'Method not allowed.']],
            $this->handle(['game' => '1'], method: 'GET')
        );
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>> what the page receives
     */
    private function handle(array $post, PsnTitleFixture $sony = new PsnTitleFixture(), string $method = 'POST'): array
    {
        $arguments = [
            __DIR__,
            $this->database->query('SELECT DATABASE()')->fetchColumn(),
            json_encode(['REQUEST_METHOD' => $method]),
            json_encode($post),
            json_encode([$sony->groups, $sony->trophies]),
        ];
        $output = (string) shell_exec(implode(' ', array_map(
            escapeshellarg(...),
            [PHP_BINARY, '-r', self::SCRIPT, '--', ...$arguments]
        )));

        return array_map(
            static fn (string $line): array => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            array_values(array_filter(array_map(trim(...), explode("\n", $output))))
        );
    }
}
