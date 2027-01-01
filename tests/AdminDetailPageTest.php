<?php

declare(strict_types=1);

use PSN100\GameAvailabilityStatus;

require_once __DIR__ . '/MysqlTestCase.php';
require_once __DIR__ . '/PageForm.php';
require_once __DIR__ . '/PageProcess.php';

final class AdminDetailPageTest extends MysqlTestCase
{
    private const string PAGE = 'admin/detail.php';
    private const string GAME = 'NPWR00020_00';
    private const array SAVED = [
        'name' => 'Tom & Jerry: "War of the Whiskers"',
        'icon_url' => 'original.png',
        'platform' => ['PS4', 'PSVR'],
        'set_version' => '01.00',
        'region' => 'EU',
        'psnprofiles_id' => '67890',
        'obsolete_ids' => '21,22',
        'message' => 'See <a href="https://example.com/?a=1&amp;b=2">this</a>.<br></textarea><b>&lt;3',
        'status' => '3',
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture->execute("INSERT INTO admin_user (username, password_hash) VALUES ('admin', '')");
        $this->fixture->addGame(
            self::GAME,
            [
                'id' => 20,
                'name' => self::SAVED['name'],
                'icon_url' => self::SAVED['icon_url'],
                'platform' => implode(',', self::SAVED['platform']),
            ],
            [
                'message' => self::SAVED['message'],
                'region' => self::SAVED['region'],
                'psnprofiles_id' => self::SAVED['psnprofiles_id'],
                'obsolete_ids' => self::SAVED['obsolete_ids'],
                'status' => GameAvailabilityStatus::OBSOLETE->value,
            ]
        );
        $this->fixture->addGame('NPWR00021_00', ['id' => 21]);
        $this->fixture->addGame('NPWR00022_00', ['id' => 22]);
    }

    public function testFindsAGameByIdAndByNpCommunicationId(): void
    {
        foreach ([['game' => '20'], ['np_communication_id' => ' ' . self::GAME], ['game' => '', 'np_communication_id' => self::GAME]] as $query) {
            $html = PageProcess::open(self::PAGE, $query, true);

            $this->assertSame(self::SAVED, $this->readFields($html));
            $this->assertStringContainsString('href="/game/20-tom-and-jerry-war-of-the-whiskers"', $html);
            $this->assertSame([], $this->findNotices($html));
        }
    }

    public function testSaysWhenThereIsNoSuchGame(): void
    {
        foreach ([['game' => '23'], ['np_communication_id' => 'NPWR00023_00']] as $query) {
            $html = PageProcess::open(self::PAGE, $query, true);

            $this->assertSame(['danger: There is no such game.'], $this->findNotices($html));
            $this->assertFalse(str_contains($html, 'name="status"'));
        }

        $this->assertSame([], $this->findNotices(PageProcess::open(self::PAGE, [], true)));
    }

    public function testSavesEverythingInTheForm(): void
    {
        $changes = [
            'name' => 'Updated Name',
            'icon_url' => 'updated.png',
            'platform' => ['PSVITA', 'PS5'],
            'set_version' => '02.00',
            'region' => 'JP',
            'psnprofiles_id' => '123',
            'obsolete_ids' => '22',
            'message' => 'Updated message',
            'status' => '1',
        ];

        $html = $this->submit($changes);

        $this->assertSame(
            ['success: Game 20 is saved, and delisted now. The totals of its players follow when they are scanned the next time.'],
            $this->findNotices($html)
        );
        $this->assertSame($changes, $this->readFields($html));
        $this->assertSame(
            [
                'name' => 'Updated Name',
                'icon_url' => 'updated.png',
                'platform' => 'PSVITA,PS5',
                'set_version' => '02.00',
                'region' => 'JP',
                'psnprofiles_id' => 123,
                'obsolete_ids' => '22',
                'message' => 'Updated message',
                'status' => 1,
            ],
            $this->fetchGame(20)
        );
        $this->assertSame('NPWR00021_00', $this->fetchGame(21)['name']);
        $this->assertSame([['GAME_DELISTED', 20]], $this->fetchChanges());
    }

    public function testChangesNothingThatTheAdminHasNotChanged(): void
    {
        $game = $this->fetchGame(20);

        // There is no status with the number 9.
        foreach ([[], ['status' => '9']] as $changes) {
            $this->assertSame(['success: There was nothing to change.'], $this->findNotices($this->submit($changes)));
            $this->assertSame($game, $this->fetchGame(20));
        }

        $this->assertSame([], $this->fetchChanges());
    }

    public function testTidiesUpWhatTheAdminHasWritten(): void
    {
        $this->submit(['name' => " New\r\n name ", 'region' => ' na', 'obsolete_ids' => ' 22, 21,,22 ']);

        $game = $this->fetchGame(20);
        $this->assertSame(['New name', 'NA', '22,21'], [$game['name'], $game['region'], $game['obsolete_ids']]);
    }

    public function testFieldsCanBeEmptied(): void
    {
        $this->submit(['region' => '', 'psnprofiles_id' => '', 'obsolete_ids' => '', 'message' => '']);

        $game = $this->fetchGame(20);
        $this->assertSame(
            [null, null, null, ''],
            [$game['region'], $game['psnprofiles_id'], $game['obsolete_ids'], $game['message']]
        );
        $this->assertSame([['GAME_UPDATE', 20]], $this->fetchChanges());
    }

    public function testKeepsWhatTheAdminHasWrittenWhenItCannotBeSaved(): void
    {
        $changes = ['name' => '<b>New</b>', 'obsolete_ids' => '21,23', 'message' => 'Use 23 instead.'];

        $html = $this->submit($changes);

        $this->assertSame(['danger: There is no game with id 23.'], $this->findNotices($html));
        $this->assertSame([...self::SAVED, ...$changes], $this->readFields($html));
        $this->assertSame(self::SAVED['name'], $this->fetchGame(20)['name']);
        $this->assertSame([], $this->fetchChanges());
    }

    public function testOffersTheStatusesThatAGameCanHave(): void
    {
        $this->fixture->addGame('MERGE_000001', ['id' => 30]);
        $version = ['parent_np_communication_id' => 'MERGE_000001'];
        $this->fixture->addGame('NPWR00031_00', ['id' => 31], ['status' => 2, ...$version]);
        // These two can be put right here.
        $this->fixture->addGame('NPWR00032_00', ['id' => 32], ['status' => 1, ...$version]);
        $this->fixture->addGame('NPWR00033_00', ['id' => 33], ['status' => 2]);
        $expected = [
            20 => ['0', '1', '3 selected', '4'],
            30 => ['0 selected', '1', '3', '4'],
            31 => ['2 selected'],
            32 => ['1 selected', '2'],
            33 => ['0', '1', '2 selected', '3', '4'],
        ];

        foreach ($expected as $gameId => $statuses) {
            $html = PageProcess::open(self::PAGE, ['game' => (string) $gameId], true);
            preg_match_all('/<option value="(\d)" (selected)?>/', $html, $options, PREG_SET_ORDER);

            $this->assertSame(
                $statuses,
                array_map(static fn (array $option): string => implode(' ', array_slice($option, 1)), $options)
            );
            $this->assertSame(
                in_array($gameId, [31, 32], true),
                str_contains($html, '<a href="?game=30">game 30</a>')
            );
        }
    }

    /**
     * @param array<string, string|list<string>> $changes what the admin changes in the form
     */
    private function submit(array $changes): string
    {
        $fields = PageForm::read(PageProcess::open(self::PAGE, ['game' => '20'], true), '[name=status]');

        return PageProcess::send(self::PAGE, [...$fields, ...$changes]);
    }

    /**
     * @return array<string, string|list<string>>
     */
    private function readFields(string $html): array
    {
        return array_diff_key(
            PageForm::read($html, '[name=status]'),
            ['_csrf_token' => '', 'task' => '', 'game' => '']
        );
    }

    /**
     * @return list<string>
     */
    private function findNotices(string $html): array
    {
        preg_match_all('~<div class="alert alert-(\w+)" role="alert">(.*?)</div>~s', $html, $notices, PREG_SET_ORDER);

        return array_map(static fn (array $notice): string => "{$notice[1]}: {$notice[2]}", $notices);
    }

    /**
     * @return array<string, int|string|null>
     */
    private function fetchGame(int $gameId): array
    {
        return $this->fixture->execute(
            'SELECT
                name, icon_url, platform, set_version, region, psnprofiles_id, obsolete_ids, message, status
            FROM trophy_title
            JOIN trophy_title_meta USING (np_communication_id)
            WHERE id = ?',
            [$gameId]
        )->fetch(PDO::FETCH_ASSOC);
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
