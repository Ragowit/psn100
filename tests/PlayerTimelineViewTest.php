<?php

declare(strict_types=1);

use PSN100\PlayerTimelineView;

require_once __DIR__ . '/TestCase.php';

final class PlayerTimelineViewTest extends TestCase
{
    public function testTheAddressChoosesTheView(): void
    {
        foreach (PlayerTimelineView::cases() as $view) {
            $this->assertSame($view, PlayerTimelineView::fromQuery($view->getQuery()));
        }

        $this->assertSame([], PlayerTimelineView::Games->getQuery());
        $this->assertSame(PlayerTimelineView::Groups, PlayerTimelineView::fromQuery(['show' => ' GROUPS ']));
        $this->assertSame(PlayerTimelineView::Games, PlayerTimelineView::fromQuery(['show' => 'nope']));
        $this->assertSame(PlayerTimelineView::Games, PlayerTimelineView::fromQuery(['show' => ['groups']]));
    }
}
