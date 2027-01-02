<?php

declare(strict_types=1);

use PSN100\Cron\DailyCronJob;
use PSN100\PsnpPlus\PsnpPlusClient;
use PSN100\PsnpPlus\PsnpPlusGame;
use PSN100\PsnpPlus\PsnpPlusList;

require_once __DIR__ . '/CronJobTestCase.php';

final class DailyCronJobTest extends CronJobTestCase
{
    private const string GAME = 'NPWR00001_00';
    private const string DELISTED_GAME = 'NPWR00002_00';
    private const string NEW_GAME = 'NPWR99999_00';

    /** The trophies in GAME, by how many of the top 10,000 players have them. The last one is unobtainable. */
    private const array TROPHY_OWNERS = [1, 3, 224, 0, 224];

    /** What GAME gives when 6,600 of them have it. */
    private const array RARITY = [
        [1, '0.01', 'LEGENDARY', 9999, '0.02', 'LEGENDARY', 6599],
        [3, '0.03', 'EPIC', 3332, '0.05', 'LEGENDARY', 2199],
        [224, '2.24', 'UNCOMMON', 43, '3.39', 'EPIC', 28],
        [0, '0.00', 'LEGENDARY', 10000, '0.00', 'LEGENDARY', 0],
        [224, '2.24', 'NONE', 0, '3.39', 'NONE', 0],
    ];

    private const string PSNP_PLUS_URL = 'data:application/json,{"list":{"12":{"trophies":[1,5],"note":"Closed"}}}';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->addTitle(self::GAME, ['default' => array_fill(0, count(self::TROPHY_OWNERS), 'bronze')]);
        $this->fixture->setUnobtainable(self::GAME, 4);
        $this->database->exec('UPDATE trophy_title_meta SET owners = 6600');
        // One player more than those who count has every trophy.
        $this->addRankedPlayers(225);
        $this->database->exec('UPDATE player_ranking SET ranking = 10001 WHERE account_id = 225');

        foreach (self::TROPHY_OWNERS as $orderId => $owners) {
            $this->earn(self::GAME, $orderId, "account_id <= {$owners} OR account_id = 225");
        }

        // Some are on their way to the trophy that nobody has.
        $this->fixture->execute(
            'INSERT INTO trophy_earned (trophy_id, account_id, progress, earned)
            SELECT ?, account_id, 7, 0 FROM player WHERE account_id <= 5',
            [$this->fixture->trophyId(self::GAME, 3)]
        );
    }

    public function testEveryTrophyGetsItsRarityAndEveryGameItsPoints(): void
    {
        foreach ([self::DELISTED_GAME, self::NEW_GAME] as $npCommunicationId) {
            $this->fixture->addTitle($npCommunicationId, ['default' => ['bronze']]);
            $this->earn($npCommunicationId, 0, 'account_id <= 24');
        }

        // The hourly job hasn't counted everyone who has the new game yet.
        $this->database->exec("UPDATE trophy_title_meta SET owners = 10 WHERE np_communication_id = 'NPWR99999_00'");
        $this->database->exec(
            "UPDATE trophy_title_meta SET owners = 6600, status = 1 WHERE np_communication_id = 'NPWR00002_00'"
        );

        $this->runJob();

        $this->assertSame(
            [
                ...self::RARITY,
                [24, '0.24', 'NONE', 0, '0.36', 'NONE', 0],
                [24, '0.24', 'RARE', 415, '100.00', 'COMMON', 0],
            ],
            $this->fetchRarity()
        );
        $this->assertSame([[23374, 8826], [0, 0], [415, 0]], $this->fetchPoints());
    }

    public function testEveryGameIsSavedWhenThereAreMany(): void
    {
        for ($number = 1; $number <= 120; $number++) {
            $npCommunicationId = sprintf('NPWR1%04d_00', $number);
            $this->fixture->addTitle($npCommunicationId, ['default' => ['bronze']]);
            $this->earn($npCommunicationId, 0, "account_id <= {$number}");
        }

        $this->runJob();

        $owners = range(1, 120);
        $this->assertSame(
            [1 + 3 + 224 + 0 + 224, ...$owners],
            array_map(intval(...), $this->database->query(
                'SELECT SUM(tm.owners) FROM trophy t JOIN trophy_meta tm ON tm.trophy_id = t.id
                GROUP BY t.np_communication_id ORDER BY t.np_communication_id'
            )->fetchAll(PDO::FETCH_COLUMN))
        );
        $this->assertSame(
            array_map(static fn (int $owners): int => intdiv(10000, $owners) - 1, $owners),
            array_slice(array_column($this->fetchPoints(), 0), 1)
        );
    }

    public function testAGameChangesAtTheSameTimeAsItsTrophies(): void
    {
        $seen = null;
        $before = [$this->fetchRarity(), $this->fetchPoints()];
        $this->jobDatabase->interruptBefore('SUM(tm.rarity_point)', function () use (&$seen): void {
            $seen = [$this->fetchRarity(), $this->fetchPoints()];
        });

        $this->runJob();

        $this->assertSame($before, $seen);
        $this->assertSame([self::RARITY, [[23374, 8826]]], [$this->fetchRarity(), $this->fetchPoints()]);
    }

    public function testTheJobDoesNotWaitForAScan(): void
    {
        $this->database->beginTransaction();
        $this->database->exec('UPDATE trophy_earned SET earned = 0');
        $this->database->exec('UPDATE player_ranking SET ranking = 10001');

        $this->runJob();

        $this->database->rollBack();
        $this->assertSame(self::RARITY, $this->fetchRarity());
    }

    public function testNoPlayerIsCountedTwiceWhenTheCountingStartsOver(): void
    {
        $this->jobDatabase->interruptBefore(
            'INSERT INTO tmp_trophy_owners',
            static fn (): never => throw new PDOException('Something went wrong.'),
            2
        );

        $this->runJob([1, 3, 1, 1, 1]);

        $this->assertSame(self::RARITY, $this->fetchRarity());
        $this->assertStringContainsString(
            'Daily job (counting owners) failed, retrying in 3 s: Something went wrong.',
            $this->fetchLog()[0]
        );
    }

    public function testSavingStartsOverWhenSomebodyElseIsChangingAGame(): void
    {
        $this->fixture->addTitle(self::NEW_GAME, ['default' => ['bronze']]);
        $sleeper = $this->standInTheWay(fn (): int|false => $this->database->exec(
            "UPDATE trophy_title_meta SET message = 'Changed' WHERE np_communication_id = 'NPWR99999_00'"
        ));
        $pauses = [];

        $psnpPlus = new PsnpPlusClient(self::PSNP_PLUS_URL);
        new DailyCronJob($this->jobDatabase, $psnpPlus, static function (int $seconds) use ($sleeper, &$pauses): void {
            $pauses[] = $seconds;

            // The job also rests for a second after every 100 players.
            if ($seconds > 1) {
                $sleeper($seconds);
            }
        })->run();

        $this->assertSame([1, 1, 1, 3], $pauses);
        $this->assertSame([...self::RARITY, [0, '0.00', 'LEGENDARY', 10000, '0.00', 'LEGENDARY', 0]], $this->fetchRarity());
        $this->assertStringContainsString('Daily job (saving the rarity) failed, retrying in 3 s', $this->fetchLog()[0]);
    }

    public function testTheListOfPsnpPlusIsReplaced(): void
    {
        new PsnpPlusList($this->database)->replace([new PsnpPlusGame(7, [1])]);

        $this->runJob();

        $this->assertSame(
            [[12, '[1, 5]', 'Closed']],
            $this->fetchRows('SELECT psnprofiles_id, trophies, note FROM psnp_plus_game')
        );
        $this->assertSame([], $this->fetchLog());
    }

    public function testTheListOfPsnpPlusStaysAsItWasWhenItCanNotBeDownloaded(): void
    {
        new PsnpPlusList($this->database)->replace([new PsnpPlusGame(7, [1])]);

        $this->runJob(psnpPlusUrl: 'data:application/json,{}');

        $this->assertSame(self::RARITY, $this->fetchRarity());
        $this->assertSame([[7]], $this->fetchRows('SELECT psnprofiles_id FROM psnp_plus_game'));
        $log = $this->fetchLog();
        $this->assertCount(1, $log);
        $this->assertStringContainsString(
            'Daily job (downloading the list of PSNP+) failed, trying again the next time: PSNP+ sent a list without',
            $log[0]
        );
    }

    /**
     * @param list<int> $pauses a second after every 100 players
     */
    private function runJob(array $pauses = [1, 1, 1], string $psnpPlusUrl = self::PSNP_PLUS_URL): void
    {
        new DailyCronJob(
            $this->jobDatabase,
            new PsnpPlusClient($psnpPlusUrl),
            $this->allowPauses(count($pauses))
        )->run();

        $this->assertSame($pauses, $this->pauses);
    }

    private function earn(string $npCommunicationId, int $orderId, string $players): void
    {
        $this->fixture->execute(
            "INSERT INTO trophy_earned (trophy_id, account_id, earned_date, earned)
            SELECT ?, account_id, '2026-01-01 00:00:00', 1 FROM player WHERE {$players}",
            [$this->fixture->trophyId($npCommunicationId, $orderId)]
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchRarity(): array
    {
        return $this->fetchRows(
            'SELECT tm.owners, tm.rarity_percent, tm.rarity_name, tm.rarity_point, tm.in_game_rarity_percent,
                tm.in_game_rarity_name, tm.in_game_rarity_point
            FROM trophy_meta tm
            JOIN trophy t ON t.id = tm.trophy_id
            ORDER BY t.np_communication_id, t.order_id'
        );
    }

    /**
     * @return list<list<int|string|null>>
     */
    private function fetchPoints(): array
    {
        return $this->fetchRows(
            'SELECT rarity_points, in_game_rarity_points FROM trophy_title_meta ORDER BY np_communication_id'
        );
    }
}
