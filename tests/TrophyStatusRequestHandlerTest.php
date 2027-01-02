<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\TrophyStatusRequestHandler;

require_once __DIR__ . '/AdminTaskEvents.php';
require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class TrophyStatusRequestHandlerTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';

    /** @var list<int> */
    private array $trophyIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::GAME, ['default' => ['bronze', 'silver', 'gold']]);
        $this->trophyIds = array_map(
            fn (int $orderId): int => $this->fixture->trophyId(self::GAME, $orderId),
            range(0, 2)
        );
    }

    public function testChangesTheTrophiesOneByOneOrAllInAGame(): void
    {
        [$bronze, $silver] = $this->trophyIds;
        $gameId = (string) $this->fixture->fetchValue('SELECT id FROM trophy_title');
        $steps = [
            [['trophy' => "{$silver}", 'status' => '1'], '1 trophy is unobtainable now.', [$silver]],
            [['trophy' => " {$bronze},{$silver}\r\n{$bronze} ", 'status' => '1'], '1 trophy is unobtainable now.', [$bronze, $silver]],
            [['game' => $gameId, 'trophy' => '', 'status' => '0'], '2 trophies are obtainable now.', []],
            [
                ['game' => $gameId, 'status' => '0'],
                'There was nothing to change: all of them were obtainable already.',
                [],
            ],
            [['game' => $gameId, 'status' => '1'], '3 trophies are unobtainable now.', $this->trophyIds],
        ];

        foreach ($steps as [$fields, $message, $unobtainable]) {
            $event = $this->handle($fields);

            $this->assertSame(['complete', $message], [$event['type'], $event['message']]);
            $this->assertSame($unobtainable, $this->fetchUnobtainable());
        }

        $this->assertSame('silver 1 (trophy ' . $silver . ')', $event['changes'][1]['field']);
    }

    public function testSaysWhichTrophiesInAMergedGameDoNotFollow(): void
    {
        $this->fixture->addTitle('NPWR00002_00', ['default' => ['bronze', 'silver']]);
        $this->fixture->addTitle('MERGE_000001', ['default' => ['bronze', 'silver', 'gold']]);
        $this->fixture->addMerge(self::GAME, 'MERGE_000001');
        $this->fixture->addMerge('NPWR00002_00', 'MERGE_000001');

        $event = $this->handle(['trophy' => implode(',', $this->trophyIds), 'status' => '1']);

        $this->assertSame('4 trophies are unobtainable now.', $event['message']);
        $this->assertSame(
            [sprintf(
                'Not unobtainable in the merged game MERGE_000001, because of another version: trophy %d, %d.',
                $this->fixture->trophyId('MERGE_000001', 0),
                $this->fixture->trophyId('MERGE_000001', 1)
            )],
            $event['notes']
        );
        $this->assertSame([], $this->handle(['trophy' => "{$this->trophyIds[2]}", 'status' => '0'])['notes']);
    }

    public function testSaysWhatIsWrong(): void
    {
        $gameId = (string) $this->fixture->fetchValue('SELECT id FROM trophy_title');
        $refusals = [
            [['trophy' => "{$this->trophyIds[0]}"], 'Choose a status.'],
            [['trophy' => "{$this->trophyIds[0]}", 'status' => '2'], 'Choose a status.'],
            [['trophy' => ' , ', 'status' => '1'], 'Fill in Game ID or Trophy ID with a number.'],
            [['game' => 'x', 'status' => '1'], 'Fill in Game ID or Trophy ID with a number.'],
            [['game' => $gameId, 'trophy' => '1', 'status' => '1'], 'Fill in only one of Game ID and Trophy ID.'],
            [['trophy' => '1,x', 'status' => '1'], 'Trophy ID has to be one or more numbers.'],
            [['trophy' => '999999999', 'status' => '1'], 'There is no trophy with id 999999999.'],
        ];

        foreach ($refusals as [$fields, $message]) {
            $this->assertSame(['type' => 'error', 'message' => $message], $this->handle($fields));
        }

        $this->assertSame([], $this->fetchUnobtainable());
    }

    public function testThePageHasAFormForIt(): void
    {
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $pages = [
            [[], ['', '1']],
            [['trophy' => '1,2', 'status' => '0'], ["1\n2", '0']],
            [['trophy' => '</textarea><b>', 'status' => ['1']], ['</textarea><b>', '0']],
        ];

        foreach ($pages as [$query, $expected]) {
            $fields = PageForm::read(PageProcess::open('admin/unobtainable.php', $query, true), '[name=trophy]');
            $this->assertSame(['', ...$expected], [$fields['game'], $fields['trophy'], $fields['status']]);
        }

        $html = PageProcess::send(
            'admin/unobtainable_process.php',
            [...$fields, 'trophy' => (string) $this->trophyIds[2], 'status' => '1']
        );
        $this->assertStringContainsString('"type":"complete","message":"1 trophy is unobtainable now."', $html);
        $this->assertSame([$this->trophyIds[2]], $this->fetchUnobtainable());
    }

    /**
     * @param array<string, string> $fields
     * @return array<string, mixed> the last thing that the page receives
     */
    private function handle(array $fields): array
    {
        $events = AdminTaskEvents::of(
            fn (AdminTaskStream $stream): AdminTaskResult => TrophyStatusRequestHandler::fromDatabase($this->database)
                ->handle(new AdminRequest('POST', $fields), $stream)
        );

        return array_last($events) ?? throw new LogicException('The page receives nothing.');
    }

    /**
     * @return list<int>
     */
    private function fetchUnobtainable(): array
    {
        return $this->fixture
            ->execute('SELECT trophy_id FROM trophy_meta WHERE status = 1 ORDER BY trophy_id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
