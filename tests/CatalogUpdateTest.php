<?php

declare(strict_types=1);

use PSN100\Catalog\CatalogChange;
use PSN100\Catalog\CatalogUpdate;
use PSN100\Catalog\StoredTitle;

require_once __DIR__ . '/TestCase.php';

final class CatalogUpdateTest extends TestCase
{
    private const array TITLE = ['name' => 'Example Game', 'detail' => 'A game.', 'set_version' => '01.00'];

    private const array GROUPS = [
        'default' => ['name' => 'Base Game', 'detail' => ''],
        '001' => ['name' => 'Expansion', 'detail' => ''],
    ];

    private const array TROPHY = [
        'group_id' => '001',
        'hidden' => 0,
        'name' => 'First',
        'detail' => 'Do it.',
        'progress_target_value' => null,
    ];

    public function testKeepsOnlyWhatIsNewOrDifferent(): void
    {
        $update = $this->createUpdate(
            [...self::TITLE, 'detail' => 'A better game.'],
            [...self::GROUPS, '002' => ['name' => 'Another', 'detail' => '']],
            [7 => [...self::TROPHY, 'hidden' => 1], 8 => self::TROPHY]
        );

        $this->assertSame(['detail' => 'A better game.'], $update->title);
        $this->assertSame(['002' => ['name' => 'Another', 'detail' => '']], $update->groups);
        $this->assertSame([7 => ['hidden' => 1], 8 => self::TROPHY], $update->trophies);
        $this->assertFalse($update->isEmpty());
        $this->assertFalse($update->isNewTitle());
        $this->assertSame(
            [false, true, false],
            [$update->isNewTrophy(7), $update->isNewTrophy(8), $update->isNewTrophy(9)]
        );
    }

    public function testNoticesEveryDifferenceInAVersion(): void
    {
        $this->assertSame(
            ['set_version' => '1.0'],
            CatalogUpdate::findChanges(['set_version' => '1.0'], ['set_version' => '01.00'])
        );
        $this->assertSame([], CatalogUpdate::findChanges(['detail' => ''], ['detail' => null]));
        $this->assertSame(['id' => 1], CatalogUpdate::findChanges(['id' => 1], null));
    }

    public function testOnlyWhatTheHistoryShowsChangesIt(): void
    {
        $this->assertTrue($this->createUpdate()->isEmpty());
        $this->assertFalse($this->createUpdate()->changesHistory());

        $expected = [
            'name' => [false, true, true],
            'detail' => [true, true, true],
            'set_version' => [true, true, null],
            'platform' => [false, true, null],
            'icon_url' => [true, true, true],
            'group_id' => [null, null, true],
            'progress_target_value' => [null, null, true],
            'hidden' => [null, null, false],
            'type' => [null, null, false],
            'reward_name' => [null, null, false],
            'reward_image_url' => [null, null, false],
        ];

        foreach ($expected as $column => [$ofTitle, $ofGroup, $ofTrophy]) {
            $changed = [$column => 'changed'];
            $updates = [
                [$ofTitle, $this->createUpdate(title: [...self::TITLE, ...$changed])],
                [$ofGroup, $this->createUpdate(groups: ['001' => [...self::GROUPS['001'], ...$changed]])],
                [$ofTrophy, $this->createUpdate(trophies: [7 => [...self::TROPHY, ...$changed]])],
            ];

            foreach ($updates as $number => [$changesHistory, $update]) {
                if ($changesHistory !== null) {
                    $this->assertSame($changesHistory, $update->changesHistory(), "{$column} {$number}");
                }
            }
        }
    }

    public function testDescribesTheChangesForAPerson(): void
    {
        $update = $this->createUpdate(
            [...self::TITLE, 'set_version' => '01.10'],
            [...self::GROUPS, '001' => ['name' => 'Big Expansion', 'detail' => 'More to do.']],
            [
                7 => [...self::TROPHY, 'name' => 'Very First', 'progress_target_value' => 5],
                8 => [...self::TROPHY, 'group_id' => 'default', 'detail' => ''],
            ]
        );

        $this->assertSame(
            [
                ['Trophy Title', 'Set Version', '01.00', '01.10'],
                ['Group "Big Expansion" (001)', 'Name', 'Expansion', 'Big Expansion'],
                ['Group "Big Expansion" (001)', 'Detail', null, 'More to do.'],
                ['Trophy "Very First" (#7) in group "Big Expansion" (001)', 'Name', 'First', 'Very First'],
                ['Trophy "Very First" (#7) in group "Big Expansion" (001)', 'Progress Target', null, '5'],
                ['Trophy "First" (#8) in group "Base Game" (default)', 'Group', null, 'default'],
                ['Trophy "First" (#8) in group "Base Game" (default)', 'Hidden', null, '0'],
                ['Trophy "First" (#8) in group "Base Game" (default)', 'Name', null, 'First'],
            ],
            array_map(
                static fn (CatalogChange $change): array => [
                    $change->context, $change->field, $change->previous, $change->current,
                ],
                $update->describe()
            )
        );
    }

    /**
     * @param array<string, string> $title
     * @param array<array-key, array<string, string>> $groups
     * @param array<int, array<string, int|string|null>> $trophies
     */
    private function createUpdate(
        array $title = self::TITLE,
        array $groups = self::GROUPS,
        array $trophies = [7 => self::TROPHY],
    ): CatalogUpdate {
        return new CatalogUpdate(
            new StoredTitle('NPWR10000_00', self::TITLE, self::GROUPS, [7 => self::TROPHY]),
            $title,
            $groups,
            $trophies
        );
    }
}
