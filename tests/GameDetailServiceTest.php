<?php

declare(strict_types=1);

use PSN100\Admin\GameDetail;
use PSN100\Admin\GameDetailService;
use PSN100\GameAvailabilityStatus;

require_once __DIR__ . '/InterruptedPdo.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class GameDetailServiceTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00020_00';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addGame(
            self::GAME,
            ['id' => 20, 'name' => 'Original Name', 'icon_url' => 'original.png', 'platform' => 'PS4'],
            [
                'message' => 'original message',
                'region' => 'EU',
                'psnprofiles_id' => 67890,
                'status' => GameAvailabilityStatus::OBSOLETE->value,
                'obsolete_ids' => '42,84',
            ]
        );
    }

    public function testFindsAGameByIdAndByNpCommunicationId(): void
    {
        $service = new GameDetailService($this->database);
        $expected = new GameDetail(
            20,
            self::GAME,
            'Original Name',
            'original.png',
            'PS4',
            'original message',
            '01.00',
            'EU',
            '67890',
            GameAvailabilityStatus::OBSOLETE,
            '42,84'
        );

        $this->assertTrue($expected == $service->getGameDetail(20));
        $this->assertTrue($expected == $service->getGameDetailByNpCommunicationId(self::GAME));
        $this->assertSame(null, $service->getGameDetail(21));
        $this->assertSame(null, $service->getGameDetailByNpCommunicationId('NPWR00021_00'));
    }

    public function testSavesTheDetailsButNotTheStatus(): void
    {
        $this->fixture->addGame('NPWR00021_00', ['id' => 21]);
        $service = new GameDetailService($this->database);
        $other = $service->getGameDetail(21);

        $saved = $service->updateGameDetail($this->createUpdatedDetail(self::GAME));

        $this->assertTrue($saved == $service->getGameDetail(20));
        $this->assertSame(
            ['Updated Name', 'updated.png', 'PS5', '02.00', 'updated message', null, null, '55,66'],
            [
                $saved->getName(),
                $saved->getIconUrl(),
                $saved->getPlatform(),
                $saved->getSetVersion(),
                $saved->getMessage(),
                $saved->getRegion(),
                $saved->getPsnprofilesId(),
                $saved->getObsoleteIds(),
            ]
        );
        $this->assertSame(GameAvailabilityStatus::OBSOLETE, $saved->getStatus());
        $this->assertTrue($other == $service->getGameDetail(21));
        $this->assertSame([['GAME_UPDATE', 20]], $this->fetchChanges());
    }

    public function testFindsTheNpCommunicationIdWhenItIsNotGiven(): void
    {
        $saved = new GameDetailService($this->database)->updateGameDetail($this->createUpdatedDetail(null));

        $this->assertSame('updated message', $saved->getMessage());
        $this->assertSame(self::GAME, $saved->getNpCommunicationId());
    }

    public function testSavesNothingWhenSomethingFails(): void
    {
        $connection = MysqlTestDatabase::openSecondConnection(InterruptedPdo::class);
        $connection->interruptBefore('trophy_title_meta', static fn () => throw new PDOException('Lost connection'));

        try {
            new GameDetailService($connection)->updateGameDetail($this->createUpdatedDetail(self::GAME));
            $this->fail('The message could not be saved.');
        } catch (PDOException $exception) {
            $this->assertSame('Lost connection', $exception->getMessage());
        }

        $this->assertSame('Original Name', $this->fixture->fetchValue('SELECT name FROM trophy_title WHERE id = 20'));
        $this->assertSame([], $this->fetchChanges());
    }

    private function createUpdatedDetail(?string $npCommunicationId): GameDetail
    {
        return new GameDetail(
            20,
            $npCommunicationId,
            'Updated Name',
            'updated.png',
            'PS5',
            'updated message',
            '02.00',
            null,
            null,
            GameAvailabilityStatus::NORMAL,
            '55,66'
        );
    }

    /**
     * @return list<array{string, int}>
     */
    private function fetchChanges(): array
    {
        return $this->fixture->execute('SELECT change_type, param_1 FROM psn100_change')->fetchAll(PDO::FETCH_NUM);
    }
}
