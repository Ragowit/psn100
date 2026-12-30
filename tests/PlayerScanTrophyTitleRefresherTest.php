<?php

declare(strict_types=1);

use PSN100\Cron\PlayerScanTrophyTitleRefresher;
use PSN100\PlayStation\PsnClient;
use PSN100\PlayStation\UserTrophyTitle;
use PSN100\Psn100Logger;

require_once __DIR__ . '/FakePsnHttpTransport.php';
require_once __DIR__ . '/MysqlTestCase.php';

final class PlayerScanTrophyTitleRefresherTest extends MysqlTestCase
{
    private const string GAME = 'NPWR40855_00';
    private const string OTHER_GAME = 'NPWR13822_00';
    private const string DATE = '2024-06-15T10:30:00Z';

    private FakePsnHttpTransport $sony;

    /** @var list<int> */
    private array $waits = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->waits = [];
    }

    public function testAnEntryThatLooksRightIsUsedAsItIs(): void
    {
        $title = $this->refresh([self::entry()]);

        $this->assertSame('2024-06-15 10:30:00', $title->lastUpdatedDate());
        $this->assertSame([[], 1, []], [$this->waits, count($this->sony->urls), $this->log()]);
    }

    public function testAnEntryWithoutADateIsAskedForAgain(): void
    {
        foreach (['', 'not a date'] as $date) {
            $title = $this->refresh([self::entry(date: $date)], [self::entry()]);

            $this->assertSame('2024-06-15 10:30:00', $title->lastUpdatedDate());
        }

        // It is up to the scan what to do when the date is still missing.
        $this->assertSame(null, $this->refresh([self::entry(date: '')], [self::entry(date: '')])->lastUpdatedDate());
        $this->assertSame([[2, 2, 2], []], [$this->waits, $this->log()]);
    }

    public function testAnEntryWithTheDataOfAnotherGameIsAskedForAgain(): void
    {
        $title = $this->refresh(
            [self::entry(iconOwner: self::OTHER_GAME, date: '2020-01-01T00:00:00Z')],
            [self::entry()]
        );

        $this->assertStringContainsString(self::GAME, $title->iconUrl());
        $this->assertSame('2024-06-15 10:30:00', $title->lastUpdatedDate());
        // The right data is used, so there is nothing to act on.
        $this->assertSame([[2], []], [$this->waits, $this->log()]);
    }

    public function testDataThatStaysWrongIsLoggedAndUsed(): void
    {
        $wrongEntry = self::entry(iconOwner: self::OTHER_GAME);

        $title = $this->refresh([$wrongEntry], [$wrongEntry]);

        $this->assertStringContainsString(self::OTHER_GAME, $title->iconUrl());
        $this->assertCount(1, $this->log());
        $this->assertStringContainsString(
            'The trophy list of Hunter had data from NPWR13822_00 in the entry for NPWR40855_00. A new request '
            . 'returned the wrong data again. Response headers: x-cache=HIT',
            $this->log()[0]
        );
    }

    public function testAnEntryThatIsGoneIsUsedAsItWas(): void
    {
        $title = $this->refresh([self::entry(date: '')], []);

        $this->assertSame([self::GAME, null], [$title->npCommunicationId(), $title->lastUpdatedDate()]);
    }

    /**
     * @param list<array<string, string>> $entries what the list has at first
     * @param list<array<string, string>> $newEntries and what it has when it is asked for again
     */
    private function refresh(array $entries, array $newEntries = []): UserTrophyTitle
    {
        $this->sony = new FakePsnHttpTransport(array_map(
            static fn (array $list): object => FakePsnHttpTransport::json(
                ['trophyTitles' => $list, 'totalItemCount' => count($list)],
                headers: ['x-cache' => 'HIT']
            ),
            [$entries, $newEntries]
        ));
        $user = new PsnClient('token', $this->sony)->user('7', 'Hunter');

        return new PlayerScanTrophyTitleRefresher(
            new Psn100Logger($this->database),
            function (int $seconds): void {
                $this->waits[] = $seconds;
            }
        )->refreshIfWrong($user, $user->trophyTitles()->current());
    }

    /**
     * @return array<string, string>
     */
    private static function entry(string $iconOwner = self::GAME, string $date = self::DATE): array
    {
        return [
            'npCommunicationId' => self::GAME,
            'npServiceName' => 'trophy',
            'trophyTitleName' => 'Sniper Elite: Resistance',
            'trophyTitleIconUrl' => "https://image.api.playstation.com/trophy/np/{$iconOwner}_00E63FD8/ABC.PNG",
            'lastUpdatedDateTime' => $date,
        ];
    }

    /**
     * @return list<string>
     */
    private function log(): array
    {
        return $this->database->query('SELECT message FROM log ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    }
}
