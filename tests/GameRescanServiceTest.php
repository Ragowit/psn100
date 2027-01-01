<?php

declare(strict_types=1);

use PSN100\Admin\GameRescanService;
use PSN100\Catalog\CatalogChange;
use PSN100\Catalog\TitleFetcher;
use PSN100\TrophyCalculator;

require_once __DIR__ . '/CatalogTestCase.php';

final class GameRescanServiceTest extends CatalogTestCase
{
    private const string NP = 'NPWR10000_00';

    private const string PLAYER = '1000000000000000001';

    private PsnTitleFixture $sony;

    /** @var list<string> */
    private array $progress = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->sony = new PsnTitleFixture(self::NP, ['default' => ['platinum', 'gold']]);
        $this->progress = [];
    }

    public function testAGameIsBroughtUpToDateWithSony(): void
    {
        $this->save($this->sony);
        new TrophyCalculator($this->database)->recalculateTitle(self::NP);
        $this->sony->trophies['trophies'][1]['trophyDetail'] = 'Do it twice.';
        $this->sony->addGroup('001', ['bronze']);

        $changes = $this->rescan($this->gameId(), $this->sony, $this->sony);

        $this->assertSame(
            [
                'Group "Group 001" (001): Name, none, Group 001',
                'Group "Group 001" (001): Icon, none, ' . $this->pictureOf('group-001'),
                'Trophy "Trophy 1" (#1) in group "Group default" (default): Detail, Do number 1., Do it twice.',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Group, none, 001',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Hidden, none, 0',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Type, none, bronze',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Name, none, Trophy 2',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Detail, none, Do number 2.',
                'Trophy "Trophy 2" (#2) in group "Group 001" (001): Icon, none, ' . $this->pictureOf('trophy-2'),
            ],
            array_map(static fn (CatalogChange $change): string => sprintf(
                '%s: %s, %s, %s',
                $change->context,
                $change->field,
                $change->previous ?? 'none',
                $change->current ?? 'none'
            ), $changes)
        );
        $this->assertSame([[1, 0, 1, 1]], $this->rows('SELECT bronze, silver, gold, platinum FROM trophy_title'));
        $this->assertSame(['GAME_HISTORY_SNAPSHOT', 'GAME_VERSION', 'GAME_RESCAN'], $this->changelog());
        $this->assertSame([
            '5 Signing in to two worker accounts…',
            '10 Fetching the game from the PlayStation Network…',
            '34 Refreshing "Group default" (1/5)…',
            '43 Refreshing "Trophy 0" (2/5)…',
            '52 Refreshing "Trophy 1" (3/5)…',
            '61 Refreshing "Group 001" (4/5)…',
            '70 Refreshing "Trophy 2" (5/5)…',
            '70 Recalculating player statistics…',
        ], $this->progress);
    }

    public function testTheNumbersOfAPlayerAreRepaired(): void
    {
        $this->save($this->sony);
        $this->fixture->addPlayer(self::PLAYER);
        $this->fixture->earn(self::NP, self::PLAYER, [1 => '2026-01-01 00:00:00']);
        $calculator = new TrophyCalculator($this->database);
        $calculator->recalculateTitle(self::NP);
        $calculator->recalculatePlayers(self::NP, [self::PLAYER => '2026-01-01 00:00:00']);
        $progress = $this->rows('SELECT progress FROM trophy_title_player');
        $this->database->exec('UPDATE trophy_title_player SET progress = 99');
        $this->database->exec('UPDATE trophy_title SET gold = 7');

        $this->assertSame([], $this->rescan($this->gameId(), $this->sony, $this->sony));

        $this->assertSame([[1]], $this->rows('SELECT gold FROM trophy_title'));
        $this->assertSame($progress, $this->rows('SELECT progress FROM trophy_title_player'));
        $this->assertSame(['GAME_RESCAN'], $this->changelog());
    }

    public function testNothingChangesWhenTheWorkersGetDifferentAnswers(): void
    {
        $this->save($this->sony);
        $wrong = clone $this->sony;
        $wrong->trophies['trophies'][1]['trophyDetail'] = 'From another game.';

        $this->assertFailure(
            'Two workers got different data for Example Game (NPWR10000_00).',
            fn () => $this->rescan($this->gameId(), $this->sony, $wrong)
        );

        $this->assertSame([], $this->changelog());
        $this->assertSame([], $this->pictureServer->urls);
    }

    public function testOnlyGamesFromSonyCanBeRescanned(): void
    {
        $this->fixture->addTitle('MERGE_000001', []);

        $this->assertFailure('Unable to find the specified game.', fn () => $this->rescan(999999));
        $this->assertFailure(
            'Can only rescan original game entries.',
            fn () => $this->rescan((int) $this->fixture->fetchValue('SELECT id FROM trophy_title'))
        );
        $this->assertSame([], $this->progress);
    }

    /**
     * @return list<CatalogChange>
     */
    private function rescan(int $gameId, ?PsnTitleFixture $answer = null, ?PsnTitleFixture $otherAnswer = null): array
    {
        $clients = $answer === null || $otherAnswer === null ? [] : [
            PsnTitleFixture::client(...array_fill(0, 3, $answer)),
            PsnTitleFixture::client(...array_fill(0, 3, $otherAnswer)),
        ];

        return new GameRescanService(
            $this->database,
            static fn (): array => $clients,
            new TitleFetcher(static fn () => null),
            $this->createUpdater($this->database),
        )->rescan($gameId, function (int $percent, string $message): void {
            $this->progress[] = "{$percent} {$message}";
        });
    }

    private function assertFailure(string $message, Closure $rescan): void
    {
        try {
            $rescan();
            $this->fail('Expected a failure: ' . $message);
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function gameId(): int
    {
        return (int) $this->fixture->fetchValue('SELECT id FROM trophy_title');
    }

    private function pictureOf(string $icon): string
    {
        return FakePictureServer::filename($this->sony->iconUrl($icon));
    }
}
