<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\GameTrophyFilter;
use PSN100\PlayerTrophy;
use PSN100\Trophy;
use PSN100\TrophyCounts;
use PSN100\TrophyProgress;
use PSN100\TrophyType;

final class GameTrophyFilterTest extends TestCase
{
    public function testFromQueryParametersEnablesUnearnedFilterWhenAllowed(): void
    {
        $filter = GameTrophyFilter::fromQueryParameters(['unearned' => '1'], true);

        $this->assertTrue($filter->shouldShowUnearnedOnly());
    }

    public function testFromQueryParametersTreatsCommonFalsyValuesAsDisabled(): void
    {
        $values = [null, false, 0, '0', 'false', 'off', 'no', ''];

        foreach ($values as $value) {
            $filter = GameTrophyFilter::fromQueryParameters(['unearned' => $value], true);

            $this->assertFalse(
                $filter->shouldShowUnearnedOnly(),
                sprintf('Expected "%s" to be treated as falsy.', var_export($value, true))
            );
        }
    }

    public function testFromQueryParametersIgnoresUserInputWhenUnearnedFilterDisallowed(): void
    {
        $filter = GameTrophyFilter::fromQueryParameters(['unearned' => true], false);

        $this->assertFalse($filter->shouldShowUnearnedOnly());
    }

    public function testShouldDisplayGroupRequiresIncompleteProgressWhenUnearnedFilterEnabled(): void
    {
        $filter = GameTrophyFilter::fromQueryParameters(['unearned' => true], true);

        $this->assertTrue($filter->shouldDisplayGroup(null));
        $this->assertTrue($filter->shouldDisplayGroup($this->createGroupPlayer(0)));
        $this->assertTrue($filter->shouldDisplayGroup($this->createGroupPlayer(50)));
        $this->assertFalse($filter->shouldDisplayGroup($this->createGroupPlayer(100)));
    }

    public function testShouldDisplayGroupAlwaysReturnsTrueWhenUnearnedFilterDisabled(): void
    {
        $filter = GameTrophyFilter::fromQueryParameters([], false);

        $this->assertTrue($filter->shouldDisplayGroup(null));
        $this->assertTrue($filter->shouldDisplayGroup($this->createGroupPlayer(0)));
        $this->assertTrue($filter->shouldDisplayGroup($this->createGroupPlayer(100)));
    }

    public function testOnlyUnearnedTrophiesAreShownWhenTheFilterIsOn(): void
    {
        $trophy = new Trophy(new Game(1, 'Game'), 1, TrophyType::Bronze, 'Trophy');

        foreach ([[[], true, true], [['unearned' => 'true'], true, false]] as [$query, $showsUnearned, $showsEarned]) {
            $filter = GameTrophyFilter::fromQueryParameters($query, true);

            $this->assertSame($showsUnearned, $filter->shouldDisplayTrophy(new PlayerTrophy($trophy)));
            $this->assertSame($showsEarned, $filter->shouldDisplayTrophy(new PlayerTrophy($trophy, true)));
        }
    }

    public function testFromQueryParametersTreatsUnexpectedTypesAsFalsy(): void
    {
        $filter = GameTrophyFilter::fromQueryParameters(['unearned' => ['unexpected']], true);

        $this->assertFalse($filter->shouldShowUnearnedOnly());
    }

    private function createGroupPlayer(int $percent): TrophyProgress
    {
        return new TrophyProgress(new TrophyCounts(), $percent);
    }
}
