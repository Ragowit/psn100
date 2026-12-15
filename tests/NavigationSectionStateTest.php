<?php

declare(strict_types=1);

use PSN100\NavigationSection;
use PSN100\NavigationSectionState;

require_once __DIR__ . '/TestCase.php';

final class NavigationSectionStateTest extends TestCase
{
    public function testActiveSectionReportsCssClassAndState(): void
    {
        $state = new NavigationSectionState(NavigationSection::Leaderboard, true);

        $this->assertSame(NavigationSection::Leaderboard, $state->getSection());
        $this->assertTrue($state->isActive());
        $this->assertSame(' active', $state->getCssClass());
    }

    public function testInactiveSectionHasEmptyCssClass(): void
    {
        $state = new NavigationSectionState(NavigationSection::Home, false);

        $this->assertFalse($state->isActive());
        $this->assertSame('', $state->getCssClass());
    }
}
