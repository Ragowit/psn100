<?php

declare(strict_types=1);

use PSN100\Igdb\IgdbGame;
use PSN100\Igdb\IgdbGameRelation;
use PSN100\Igdb\IgdbGameRepository;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchRepository;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\Igdb\IgdbRelation;
use PSN100\Igdb\IgdbStateRepository;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class IgdbRepositoryTest extends MysqlTestCase
{
    private const string TITLE = 'NPWR00001_00';
    private const string LONG_AGO = '2020-01-01 00:00:00';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame(self::TITLE);
    }

    public function testALinkIsReplaced(): void
    {
        $this->fixture->insert('igdb_link', [
            'np_communication_id' => self::TITLE,
            'igdb_game_id' => 1,
            'source' => IgdbLinkSource::Admin->value,
            'linked_at' => self::LONG_AGO,
            'missing_at' => self::LONG_AGO,
        ]);

        new IgdbLinkRepository($this->database)->save(self::TITLE, 2, IgdbLinkSource::Automatic);

        $this->assertSame(
            [[self::TITLE, 2, IgdbLinkSource::Automatic->value, 1, null]],
            $this->fetchRows(
                'SELECT np_communication_id, igdb_game_id, source, linked_at > NOW() - INTERVAL 1 MINUTE, missing_at
                FROM igdb_link'
            )
        );
    }

    public function testAMatchAttemptIsReplaced(): void
    {
        $matches = new IgdbMatchRepository($this->database);
        $matches->record(self::TITLE, IgdbMatchResult::NoMatch, 0, new DateTimeImmutable(self::LONG_AGO));
        $matches->record(self::TITLE, IgdbMatchResult::Ambiguous, 256, new DateTimeImmutable('2026-12-31 01:02:03'));

        $this->assertSame(
            [[self::TITLE, IgdbMatchResult::Ambiguous->value, 255, '2026-12-31 01:02:03']],
            $this->fetchRows('SELECT np_communication_id, result, matching_games, attempted_at FROM igdb_match_attempt')
        );
    }

    public function testTheTimeOfAStateIsWhenItWasSavedLast(): void
    {
        $state = new IgdbStateRepository($this->database);

        foreach (['old', 'new'] as $value) {
            $this->fixture->execute(
                'REPLACE INTO igdb_state (name, value, updated_at) VALUES (?, ?, ?)',
                [IgdbStateRepository::ACCESS_TOKEN, 'old', self::LONG_AGO]
            );
            $state->set(IgdbStateRepository::ACCESS_TOKEN, $value);

            $this->assertSame($value, $state->get(IgdbStateRepository::ACCESS_TOKEN));
            $this->assertSame(
                [[1]],
                $this->fetchRows('SELECT updated_at > NOW() - INTERVAL 1 MINUTE FROM igdb_state')
            );
        }
    }

    public function testAGameIsReplaced(): void
    {
        $games = new IgdbGameRepository($this->database);
        $games->save($this->createGame());
        $this->fixture->execute('UPDATE igdb_game SET fetched_at = ?', [self::LONG_AGO]);
        $games->save(new IgdbGame(
            7,
            'New',
            'https://www.igdb.com/games/new',
            null,
            new DateTimeImmutable('2026-12-31 01:02:03'),
            [
                new IgdbGameRelation(IgdbRelation::Developer, 12, 'Other studio'),
                new IgdbGameRelation(IgdbRelation::Genre, 12, 'Role-playing'),
            ],
            [167 => new DateTimeImmutable('2026-12-30')]
        ));

        $this->assertSame(
            [[7, 'New', 'https://www.igdb.com/games/new', null, null, '2026-12-31 01:02:03', 1]],
            $this->fetchRows(
                'SELECT
                    id, name, url, playstation_store_url, first_release_date, igdb_updated_at,
                    fetched_at > NOW() - INTERVAL 1 MINUTE
                FROM igdb_game'
            )
        );
        $this->assertSame(
            [[5, 12, 0, 'Other studio'], [1, 12, 1, 'Role-playing']],
            $this->fetchRelations()
        );
        $this->assertSame([[7, 167, '2026-12-30']], $this->fetchRows('SELECT * FROM igdb_release_date'));
    }

    public function testOnlyGamesAndNamesThatNothingLinksToAreRemoved(): void
    {
        $games = new IgdbGameRepository($this->database);
        $games->save($this->createGame());
        $games->save(new IgdbGame(
            8,
            'Linked',
            '',
            null,
            new DateTimeImmutable(self::LONG_AGO),
            [new IgdbGameRelation(IgdbRelation::Genre, 12, 'RPG')],
            [48 => new DateTimeImmutable(self::LONG_AGO)]
        ));
        new IgdbLinkRepository($this->database)->save(self::TITLE, 8, IgdbLinkSource::Admin);

        $games->deleteUnlinked();

        $this->assertSame([[8]], $this->fetchRows('SELECT id FROM igdb_game'));
        $this->assertSame([[8, 48, '2020-01-01']], $this->fetchRows('SELECT * FROM igdb_release_date'));
        $this->assertSame([[1, 12, 0, 'RPG']], $this->fetchRelations());
        $this->assertSame([['RPG']], $this->fetchRows('SELECT name FROM igdb_entity'));
    }

    public function testAGameIsSavedCompletelyOrNotAtAll(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore(
            'INSERT INTO igdb_release_date',
            static fn () => throw new PDOException('Lost connection')
        );

        try {
            new IgdbGameRepository($connection)->save($this->createGame());
            $this->fail('The game was saved.');
        } catch (PDOException $exception) {
            $this->assertSame('Lost connection', $exception->getMessage());
        }

        $this->assertFalse($connection->inTransaction());
        $this->assertSame([], $this->fetchRows('SELECT id FROM igdb_game UNION ALL SELECT id FROM igdb_entity'));
    }

    private function createGame(): IgdbGame
    {
        return new IgdbGame(
            7,
            'Old',
            'https://www.igdb.com/games/old',
            new DateTimeImmutable('2019-01-02'),
            new DateTimeImmutable(self::LONG_AGO),
            [
                new IgdbGameRelation(IgdbRelation::Genre, 12, 'RPG'),
                new IgdbGameRelation(IgdbRelation::Genre, 13, 'Simulator'),
                new IgdbGameRelation(IgdbRelation::Developer, 12, 'Studio'),
            ],
            [48 => new DateTimeImmutable('2019-01-02'), 167 => new DateTimeImmutable('2020-11-12')],
            'https://store.playstation.com/concept/1'
        );
    }

    /**
     * @return list<list<int|string|null>> relation, entity id, position and name
     */
    private function fetchRelations(): array
    {
        return $this->fetchRows(
            'SELECT relation.relation, relation.entity_id, relation.position, entity.name
            FROM igdb_game_entity relation
            JOIN igdb_entity entity ON entity.type = relation.entity_type AND entity.id = relation.entity_id
            ORDER BY relation.igdb_game_id, relation.position'
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchRows(string $sql): array
    {
        return $this->fixture->execute($sql)->fetchAll(PDO::FETCH_NUM);
    }
}
