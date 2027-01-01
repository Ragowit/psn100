<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;
use PSN100\GameStatusService;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class GameStatusServiceTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';

    private int $gameId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->gameId = $this->fixture->addGame(self::GAME);
    }

    public function testSavesTheStatusAndAddsItToTheChangelog(): void
    {
        $service = new GameStatusService($this->database);

        $this->assertSame('delisted', $service->updateGameStatus($this->gameId, GameAvailabilityStatus::DELISTED));
        $this->assertSame([1, [['GAME_DELISTED', $this->gameId]]], $this->fetchStatusAndChanges());

        $this->assertSame('merged', $service->updateGameStatus($this->gameId, GameAvailabilityStatus::MERGED));
        $this->assertSame(
            [2, [['GAME_DELISTED', $this->gameId], ['GAME_MERGE', $this->gameId]]],
            $this->fetchStatusAndChanges()
        );
    }

    public function testRefusesAGameThatDoesNotExist(): void
    {
        foreach ([$this->gameId + 1 => 'Unable to find the specified game.', -5 => 'Game ID must be a non-negative integer.'] as $gameId => $message) {
            try {
                new GameStatusService($this->database)->updateGameStatus($gameId, GameAvailabilityStatus::DELISTED);
                $this->fail('The game does not exist.');
            } catch (InvalidArgumentException $exception) {
                $this->assertSame($message, $exception->getMessage());
            }
        }

        $this->assertFalse($this->database->inTransaction());
        $this->assertSame([0, []], $this->fetchStatusAndChanges());
    }

    public function testSavesNothingWhenTheChangelogFails(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('psn100_change', static fn () => throw new PDOException('Lost connection'));

        try {
            new GameStatusService($connection)->updateGameStatus($this->gameId, GameAvailabilityStatus::OBSOLETE);
            $this->fail('The change could not be added to the changelog.');
        } catch (PDOException $exception) {
            $this->assertSame('Lost connection', $exception->getMessage());
        }

        $this->assertFalse($connection->inTransaction());
        $this->assertSame([0, []], $this->fetchStatusAndChanges());
    }

    /**
     * @return array{int, list<array{string, int}>}
     */
    private function fetchStatusAndChanges(): array
    {
        return [
            $this->fixture->fetchValue('SELECT status FROM trophy_title_meta WHERE np_communication_id = ?', [self::GAME]),
            $this->fixture->execute('SELECT change_type, param_1 FROM psn100_change ORDER BY id')->fetchAll(PDO::FETCH_NUM),
        ];
    }
}
