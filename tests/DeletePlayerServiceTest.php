<?php

declare(strict_types=1);

use PSN100\Admin\DeletePlayerService;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class DeletePlayerServiceTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';

    /** The tables with data about players, and how much the players of these tests have in each. */
    private const array ROWS = [
        'player' => 1,
        'trophy_earned' => 2,
        'trophy_title_player' => 1,
        'player_ranking' => 1,
        'player_report' => 1,
        'player_cheat_finding' => 1,
        'player_cheat_manual_flag' => 1,
        'player_queue' => 1,
        'log' => 1,
    ];

    private DeletePlayerService $service;

    private int $ruleId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::GAME, ['default' => ['bronze', 'bronze']]);
        $this->ruleId = $this->fixture->insert('cheat_rule', ['np_communication_id' => self::GAME]);
        $this->service = new DeletePlayerService($this->database);
    }

    public function testFindsAPlayerByAccountIdAndByOnlineId(): void
    {
        $this->fixture->addPlayer('1001', ['online_id' => 'ExampleUser']);
        $player = ['account_id' => '1001', 'online_id' => 'ExampleUser'];

        $this->assertSame($player, $this->service->findPlayerByAccountId('1001'));
        $this->assertSame($player, $this->service->findPlayerByOnlineId('exampleuser'));
        $this->assertSame(null, $this->service->findPlayerByAccountId('9999'));
        $this->assertSame(null, $this->service->findPlayerByOnlineId('MissingUser'));
    }

    public function testDeletesEverythingAboutThePlayerAndNothingElse(): void
    {
        $this->addPlayer('2002', 'PlayerOne');
        $this->addPlayer('3003', 'PlayerTwo');

        $this->assertSame(self::ROWS, $this->service->deletePlayerByAccountId('2002'));
        $this->assertSame(array_fill_keys(array_keys(self::ROWS), 0), $this->countRows('2002', 'PlayerOne'));
        $this->assertSame(self::ROWS, $this->countRows('3003', 'PlayerTwo'));
        $this->assertSame(0, $this->fixture->fetchValue('SELECT COUNT(*) FROM player_opt_out'));
    }

    public function testDeletesNoLogEntriesAboutAnAccountIdThatOnlyEndsTheSame(): void
    {
        $this->addPlayer('2002', 'PlayerOne');
        $messages = ['Scan failed for player 92002', 'Sony issues with OtherUser (92002).'];
        foreach ($messages as $message) {
            $this->fixture->insert('log', ['message' => $message]);
        }

        $this->service->deletePlayerByAccountId('2002');

        $this->assertSame(
            $messages,
            $this->fixture->execute('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function testAnOptOutIsRememberedAndKeepsWhatThePlayerIsTaggedFor(): void
    {
        $this->addPlayer('2002', 'PlayerOne');

        $counts = $this->service->deletePlayerByAccountId('2002', optOut: true);

        $this->assertSame(0, $counts['player_cheat_finding']);
        $this->assertFalse(array_key_exists('player_cheat_manual_flag', $counts));
        $this->assertSame(
            ['player_cheat_finding' => 1, 'player_cheat_manual_flag' => 1],
            array_filter($this->countRows('2002', 'PlayerOne'))
        );

        $this->service->deletePlayerByAccountId('2002', optOut: true);

        $this->assertSame([2002], $this->fetchOptedOut());
    }

    public function testKeepsOnlyTheFindingsOfRulesThatTagPlayers(): void
    {
        $this->addPlayer('2002', 'PlayerOne');
        $rules = [['mode' => 'review', 'is_active' => 1], ['mode' => 'auto', 'is_active' => 0]];
        foreach ($rules as $index => $rule) {
            $this->addFinding(
                '2002',
                $this->fixture->insert('cheat_rule', ['np_communication_id' => self::GAME, 'order_id' => $index + 1, ...$rule])
            );
        }

        $counts = $this->service->deletePlayerByAccountId('2002', keepCheatRecord: true);

        $this->assertSame(2, $counts['player_cheat_finding']);
        $this->assertSame([$this->ruleId], $this->fixture->execute('SELECT rule_id FROM player_cheat_finding')->fetchAll(PDO::FETCH_COLUMN));
        $this->assertSame([], $this->fetchOptedOut());
    }

    public function testDeletesNothingWhenSomethingFails(): void
    {
        $this->addPlayer('2002', 'PlayerOne');
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('DELETE FROM log', static fn () => throw new PDOException('Lost connection'));

        try {
            new DeletePlayerService($connection)->deletePlayerByAccountId('2002');
            $this->fail('The player should not be deleted.');
        } catch (PDOException $exception) {
            $this->assertSame('Lost connection', $exception->getMessage());
        }

        $this->assertFalse($connection->inTransaction());
        $this->assertSame(self::ROWS, $this->countRows('2002', 'PlayerOne'));
    }

    private function addPlayer(string $accountId, string $onlineId): void
    {
        $this->fixture->addPlayer($accountId, ['online_id' => $onlineId]);
        $this->fixture->earn(self::GAME, $accountId, ['2026-01-01 00:00:00', '2026-01-02 00:00:00']);
        $this->fixture->addProgress(self::GAME, $accountId);
        $this->fixture->insert('player_ranking', ['account_id' => $accountId]);
        $this->fixture->insert('player_report', ['account_id' => $accountId]);
        $this->addFinding($accountId, $this->ruleId);
        $this->fixture->insert('player_cheat_manual_flag', ['account_id' => $accountId]);
        $this->fixture->insert('player_queue', ['online_id' => $onlineId]);
        $this->fixture->insert('log', ['message' => "Cheat detection failed for {$onlineId} ({$accountId}): Gone"]);
    }

    private function addFinding(string $accountId, int $ruleId): void
    {
        $this->fixture->insert(
            'player_cheat_finding',
            ['account_id' => $accountId, 'rule_id' => $ruleId, 'np_communication_id' => self::GAME]
        );
    }

    /**
     * @return array<string, int> by table
     */
    private function countRows(string $accountId, string $onlineId): array
    {
        $counts = [];

        foreach (array_keys(self::ROWS) as $table) {
            [$condition, $value] = match ($table) {
                'player_queue' => ['online_id = ?', $onlineId],
                'log' => ['message LIKE ?', "%({$accountId})%"],
                default => ['account_id = ?', $accountId],
            };
            $counts[$table] = $this->fixture->fetchValue("SELECT COUNT(*) FROM {$table} WHERE {$condition}", [$value]);
        }

        return $counts;
    }

    /**
     * @return list<int>
     */
    private function fetchOptedOut(): array
    {
        return $this->fixture->execute('SELECT account_id FROM player_opt_out')->fetchAll(PDO::FETCH_COLUMN);
    }
}
