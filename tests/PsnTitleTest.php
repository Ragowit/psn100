<?php

declare(strict_types=1);

use PSN100\PlayStation\PsnInvalidResponseException;
use PSN100\PlayStation\PsnTitle;
use PSN100\PlayStation\PsnTrophy;
use PSN100\PlayStation\PsnTrophyGroup;
use PSN100\TrophyType;

require_once __DIR__ . '/PsnTitleFixture.php';
require_once __DIR__ . '/TestCase.php';

final class PsnTitleTest extends TestCase
{
    public function testATitleIsPutTogetherFromBothAnswers(): void
    {
        $sony = new PsnTitleFixture('NPWR10000_00', ['default' => ['platinum', 'gold'], '001' => ['bronze']]);
        $sony->groups['trophySetVersion'] = ' 01.10 ';
        $sony->groups['trophyTitlePlatform'] = 'PS5, PSPC';
        $sony->groups['trophyGroups'][1]['trophyGroupDetail'] = 'Expansion.';
        $sony->trophies['trophies'][1] = [
            ...$sony->trophies['trophies'][1],
            'trophyHidden' => true,
            'trophyProgressTargetValue' => '250',
            'trophyRewardName' => 'Avatar',
            'trophyRewardImageUrl' => 'https://example.test/reward.png',
        ];
        $trophy = static fn (int $id, TrophyType $type, bool $hidden = false, mixed ...$reward): PsnTrophy
            => new PsnTrophy(
                $id,
                $hidden,
                $type,
                "Trophy {$id}",
                "Do number {$id}.",
                $sony->iconUrl("trophy-{$id}"),
                ...$reward
            );

        $expected = new PsnTitle(
            'NPWR10000_00',
            'Example Game',
            'A game for the tests.',
            $sony->iconUrl('title'),
            '01.10',
            ['PS5', 'PC'],
            [
                new PsnTrophyGroup('default', 'Group default', '', $sony->iconUrl('group-default'), [
                    $trophy(0, TrophyType::Platinum),
                    $trophy(1, TrophyType::Gold, true, 250, 'Avatar', 'https://example.test/reward.png'),
                ]),
                new PsnTrophyGroup('001', 'Group 001', 'Expansion.', $sony->iconUrl('group-001'), [
                    $trophy(2, TrophyType::Bronze),
                ]),
            ],
        );

        $this->assertSame($expected->toArray(), $sony->read()->toArray());
        $this->assertTrue($sony->read()->isComplete);
    }

    public function testTheOrderOfGroupsAndTrophiesDoesNotMatter(): void
    {
        $sony = new PsnTitleFixture(types: ['default' => ['platinum', 'gold'], '001' => ['bronze'], '100' => ['gold']]);
        $title = $sony->read();
        $sony->groups['trophyGroups'] = array_reverse($sony->groups['trophyGroups']);
        $sony->trophies['trophies'] = array_reverse($sony->trophies['trophies']);

        $this->assertSame($title->toArray(), $sony->read()->toArray());

        $sony->trophies['trophies'][0]['trophyDetail'] = 'Something else.';
        $this->assertFalse($title->toArray() === $sony->read()->toArray());
    }

    public function testAnswersOfDifferentAgeGiveWhatTheyHaveInCommon(): void
    {
        $sony = new PsnTitleFixture(types: ['default' => ['bronze'], '001' => ['silver'], '002' => ['gold']]);
        unset($sony->groups['trophyGroups'][1], $sony->trophies['trophies'][2]);

        $title = $sony->read();

        $this->assertFalse($title->isComplete);
        $this->assertSame(['default'], array_column($title->groups, 'id'));
        $this->assertCount(1, $title->groups[0]->trophies);
    }

    public function testATitleWithoutWhatEveryTitleHasIsRefused(): void
    {
        $changes = [
            'trophyTitleName' => static function (PsnTitleFixture $sony): void {
                $sony->groups['trophyTitleName'] = ' ';
            },
            'trophyTitleIconUrl' => static function (PsnTitleFixture $sony): void {
                unset($sony->groups['trophyTitleIconUrl']);
            },
            'trophySetVersion' => static function (PsnTitleFixture $sony): void {
                $sony->groups['trophySetVersion'] = null;
            },
            'without a platform' => static function (PsnTitleFixture $sony): void {
                $sony->groups['trophyTitlePlatform'] = ',';
            },
            'trophyGroups' => static function (PsnTitleFixture $sony): void {
                unset($sony->groups['trophyGroups']);
            },
            'no trophies in any group' => static function (PsnTitleFixture $sony): void {
                $sony->trophies['trophies'] = [];
            },
            'trophyId' => static function (PsnTitleFixture $sony): void {
                unset($sony->trophies['trophies'][0]['trophyId']);
            },
            'trophyGroupId' => static function (PsnTitleFixture $sony): void {
                unset($sony->trophies['trophies'][0]['trophyGroupId']);
            },
            'unknown type "diamond"' => static function (PsnTitleFixture $sony): void {
                $sony->trophies['trophies'][0]['trophyType'] = 'diamond';
            },
        ];

        foreach ($changes as $message => $change) {
            $sony = new PsnTitleFixture();
            $change($sony);

            try {
                $sony->read();
                $this->fail('Expected a title to be refused: ' . $message);
            } catch (PsnInvalidResponseException $exception) {
                $this->assertStringContainsString($message, $exception->getMessage());
            }
        }
    }

    public function testATrophyCanBeShortOfAlmostEverything(): void
    {
        $sony = new PsnTitleFixture(types: ['default' => ['bronze']]);
        $sony->trophies['trophies'] = [
            ['trophyId' => 0, 'trophyType' => 'bronze', 'trophyGroupId' => 'default', 'trophyProgressTargetValue' => ''],
        ];

        $this->assertSame(
            new PsnTrophy(0, false, TrophyType::Bronze, '', '', '')->toArray(),
            $sony->read()->groups[0]->trophies[0]->toArray()
        );
    }
}
