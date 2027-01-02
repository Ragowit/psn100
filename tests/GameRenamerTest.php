<?php

declare(strict_types=1);

use PSN100\GameName\GameRenamer;

require_once __DIR__ . '/MysqlTestCase.php';

final class GameRenamerTest extends MysqlTestCase
{
    private const string GAME = 'NPWR00001_00';

    public function testAGameGetsTheNameThatItHasOnIgdb(): void
    {
        $this->addGame('SHREK 2 PARTY', 'Shrek 2 Party');
        $this->fixture->addGame('NPWR00002_00', ['name' => 'Shrek 2 Party']);

        new GameRenamer($this->database)->renameAfterIgdb(self::GAME, 'Shrek 2: Party');

        $this->assertSame('Shrek 2: Party', $this->fetchName(self::GAME));
        $this->assertSame('Shrek 2 Party', $this->fetchName('NPWR00002_00'));
        $this->assertSame(
            ['IGDB automatic match renamed "Shrek 2 Party" (NPWR00001_00) to "Shrek 2: Party".'],
            $this->fetchLog()
        );
    }

    public function testACorrectedNameStays(): void
    {
        foreach (['Shrek 2 party', 'Shrek 2 - Party', 'Shrek II Party'] as $number => $name) {
            $np = "NPWR0000{$number}_00";
            $this->addGame('SHREK 2 PARTY', $name, $np);

            new GameRenamer($this->database)->renameAfterIgdb($np, 'Shrek 2: Party');

            $this->assertSame($name, $this->fetchName($np));
        }

        $this->assertSame([], $this->fetchLog());
    }

    public function testANameThatIsTheSameOnIgdbLeavesNoTrace(): void
    {
        $this->addGame('SHREK 2 PARTY', 'Shrek 2 Party');

        new GameRenamer($this->database)->renameAfterIgdb(self::GAME, 'Shrek 2 Party');

        $this->assertSame('Shrek 2 Party', $this->fetchName(self::GAME));
        $this->assertSame([], $this->fetchLog());
    }

    public function testTheOtherNamesTellHowTheSiteWroteTheName(): void
    {
        $this->fixture->addGame('NPWR00002_00', ['name' => 'Hot Wheels: Infinite Rush']);
        $this->fixture->addGame('NPWR00003_00', ['name' => 'Hot Wheels: Monster Trucks']);
        $this->addGame('Hot Wheels Lets Race', 'Hot Wheels: Lets Race');

        new GameRenamer($this->database)->renameAfterIgdb(self::GAME, 'Hot Wheels: Let\'s Race');

        $this->assertSame('Hot Wheels: Let\'s Race', $this->fetchName(self::GAME));
    }

    public function testAGameWithoutTrophyGroupsStaysAsItIs(): void
    {
        $this->fixture->addGame(self::GAME, ['name' => 'Shrek 2 Party']);

        new GameRenamer($this->database)->renameAfterIgdb(self::GAME, 'Shrek 2: Party');

        $this->assertSame('Shrek 2 Party', $this->fetchName(self::GAME));
    }

    private function addGame(string $sonyName, string $name, string $npCommunicationId = self::GAME): void
    {
        $this->fixture->addGame($npCommunicationId, ['name' => $name]);

        foreach (['default' => $sonyName, '001' => 'Shrek 2: The Party'] as $groupId => $groupName) {
            $this->fixture->insert('trophy_group', [
                'np_communication_id' => $npCommunicationId,
                'group_id' => $groupId,
                'name' => $groupName,
                'detail' => '',
                'icon_url' => '',
            ]);
        }
    }

    private function fetchName(string $npCommunicationId): mixed
    {
        return $this->fixture->fetchValue(
            'SELECT name FROM trophy_title WHERE np_communication_id = ?',
            [$npCommunicationId]
        );
    }

    /**
     * @return list<mixed>
     */
    private function fetchLog(): array
    {
        return $this->fixture->execute('SELECT message FROM log')->fetchAll(PDO::FETCH_COLUMN);
    }
}
