<?php

declare(strict_types=1);

use PSN100\Admin\GameDetail;
use PSN100\Admin\GameDetailService;
use PSN100\ChangelogEntryType;
use PSN100\GameAvailabilityStatus;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbMatchResult;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class GameDetailServiceTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00020_00';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame(self::GAME, ['id' => 20, 'name' => 'Game', 'icon_url' => 'game.png']);
    }

    public function testSaysWhatTheChangelogSays(): void
    {
        $changes = [
            [['name' => 'New name'], ChangelogEntryType::GAME_UPDATE],
            [['status' => GameAvailabilityStatus::DELISTED], ChangelogEntryType::GAME_DELISTED],
            [['message' => 'Delisted.'], ChangelogEntryType::GAME_UPDATE],
            [
                ['status' => GameAvailabilityStatus::DELISTED_AND_OBSOLETE, 'message' => 'Obsolete.'],
                ChangelogEntryType::GAME_DELISTED_AND_OBSOLETE,
            ],
            [[], null],
            [['status' => GameAvailabilityStatus::NORMAL], ChangelogEntryType::GAME_NORMAL],
        ];
        $service = new GameDetailService($this->database);
        $entries = [];

        foreach ($changes as [$change, $type]) {
            $this->assertSame($type, $service->save($this->change($change)));

            if ($type !== null) {
                $entries[] = [$type->value, 20];
            }

            $this->assertSame($entries, $this->fetchChanges());
        }
    }

    public function testRefusesWhatCannotBeRight(): void
    {
        $this->fixture->addGame('NPWR00021_00', ['id' => 21]);
        $this->fixture->addGame('MERGE_000001', ['id' => 30]);
        $this->fixture->addGame(
            'NPWR00031_00',
            ['id' => 31],
            ['status' => 2, 'parent_np_communication_id' => 'MERGE_000001']
        );
        $listOfIds = 'Obsolete Game IDs has to be one or more numbers with commas between.';
        $refusals = [
            [20, ['name' => ''], 'Fill in the name.'],
            [20, ['platform' => ''], 'Choose at least one platform.'],
            [20, ['region' => 'EUR'], 'The region has to be two letters, such as EU.'],
            [20, ['region' => "EU\n"], 'The region has to be two letters, such as EU.'],
            [20, ['psnprofilesId' => '12a'], 'PSNProfiles ID has to be a number.'],
            [20, ['psnprofilesId' => '0'], 'PSNProfiles ID has to be a number.'],
            [20, ['obsoleteIds' => 'NPWR00021_00'], $listOfIds],
            [20, ['obsoleteIds' => '21 30'], $listOfIds],
            [20, ['obsoleteIds' => '021'], $listOfIds],
            [20, ['obsoleteIds' => '21,20'], 'A game can\'t replace itself.'],
            [20, ['obsoleteIds' => '22,21,23'], 'There is no game with id 22 or 23.'],
            [
                20,
                ['status' => GameAvailabilityStatus::MERGED],
                'The game isn\'t a version of any merged game. Merge it on the page for that.',
            ],
            [
                31,
                ['status' => GameAvailabilityStatus::NORMAL],
                'The game is a version of game 30. Take it out on the page for splitting merged games.',
            ],
        ];
        $service = new GameDetailService($this->database);
        $games = [$service->find(20), $service->find(31)];

        foreach ($refusals as [$gameId, $change, $message]) {
            $this->assertRefused($message, fn () => $service->save($this->change($change, $gameId)));
        }

        $this->assertSame(var_export($games, true), var_export([$service->find(20), $service->find(31)], true));
        $this->assertSame([], $this->fetchChanges());
    }

    public function testRefusesAGameThatHasBeenDeleted(): void
    {
        $game = $this->change(['name' => 'New name']);
        $this->fixture->execute('DELETE FROM trophy_title');

        $this->assertRefused(
            'There is no game with id 20.',
            fn () => new GameDetailService($this->database)->save($game)
        );
    }

    public function testSavesNothingWhenSomethingFails(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('psn100_change', static fn () => throw new PDOException('Lost connection'));

        $this->assertRefused(
            'Lost connection',
            fn () => new GameDetailService($connection)->save($this->change(['name' => 'New name']))
        );
        $this->assertSame('Game', $this->fixture->fetchValue('SELECT name FROM trophy_title'));
        $this->assertFalse($connection->inTransaction());
    }

    public function testIgdbIsAskedAgainAtOnceWhenTheNameOrThePlatformIsCorrected(): void
    {
        $tried = new DateTimeImmutable('2026-12-31');
        $matches = new IgdbMatchRepository($this->database);
        $service = new GameDetailService($this->database);
        $this->fixture->addGame('NPWR00021_00');
        $matches->record('NPWR00021_00', IgdbMatchResult::NoMatch, 0, $tried);

        foreach (
            [
                [['message' => 'Hello.'], []],
                [['name' => 'New name'], [self::GAME]],
                [['platform' => 'PS4,PS5'], [self::GAME]],
                [['name' => 'new name'], [self::GAME]],
            ] as [$change, $due]
        ) {
            $matches->record(self::GAME, IgdbMatchResult::NoMatch, 0, $tried);

            $this->assertSame(ChangelogEntryType::GAME_UPDATE, $service->save($this->change($change)));

            $this->assertSame($due, array_column($matches->findDue(10, $tried), 'npCommunicationId'));
        }

        $matches->record(self::GAME, IgdbMatchResult::Linked, 1, $tried);
        new IgdbLinkRepository($this->database)->save(self::GAME, 7, IgdbLinkSource::Automatic);
        $this->assertSame(ChangelogEntryType::GAME_UPDATE, $service->save($this->change(['name' => 'Another name'])));
        $this->assertSame(2, $this->fixture->fetchValue('SELECT COUNT(*) FROM igdb_match_attempt'));
    }

    public function testWaitsForAMerge(): void
    {
        $this->fixture->addGame('MERGE_000001', ['id' => 30]);
        $connection = MysqlTestDatabase::openSecondConnection();
        $connection->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $this->database->beginTransaction();
        $this->database->exec(
            "UPDATE trophy_title_meta SET status = 2, parent_np_communication_id = 'MERGE_000001'
            WHERE np_communication_id = '" . self::GAME . "'"
        );
        $waits = [];
        $service = new GameDetailService($connection, function (int $seconds) use (&$waits): void {
            $waits[] = $seconds;
            $this->database->commit();
        });

        $this->assertRefused(
            'The game is a version of game 30. Take it out on the page for splitting merged games.',
            fn () => $service->save($this->change(['status' => GameAvailabilityStatus::DELISTED]))
        );
        $this->assertSame([5], $waits);
    }

    public function testLetsNothingElseChangeTheGameMeanwhile(): void
    {
        $tries = 0;
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('UPDATE trophy_title', function () use (&$tries): void {
            $tries++;
            $this->assertRefused(
                'SQLSTATE[HY000]: General error: 3572 Statement aborted because lock(s) could not be acquired '
                    . 'immediately and NOWAIT is set.',
                fn () => $this->fixture->execute('SELECT * FROM trophy_title_meta FOR UPDATE NOWAIT')
            );
        });

        (void) new GameDetailService($connection)->save($this->change(['name' => 'New name']));

        $this->assertSame(1, $tries);
    }

    /**
     * @param array<string, string|GameAvailabilityStatus> $changes
     */
    private function change(array $changes, int $gameId = 20): GameDetail
    {
        $game = new GameDetailService($this->database)->find($gameId)
            ?? throw new LogicException('There is no such game.');

        return new GameDetail(...[...get_object_vars($game), ...$changes]);
    }

    private function assertRefused(string $message, Closure $save): void
    {
        try {
            $save();
        } catch (RuntimeException $exception) {
            $this->assertSame($message, $exception->getMessage());

            return;
        }

        $this->fail("It could be saved: {$message}");
    }

    /**
     * @return list<array{string, int}>
     */
    private function fetchChanges(): array
    {
        return $this->fixture->execute('SELECT change_type, param_1 FROM psn100_change ORDER BY id')
            ->fetchAll(PDO::FETCH_NUM);
    }
}
