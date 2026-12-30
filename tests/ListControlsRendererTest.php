<?php

declare(strict_types=1);

use PSN100\FilterCheckbox;
use PSN100\ListControlsRenderer;
use PSN100\PlayerLogSort;

require_once __DIR__ . '/TestCase.php';

final class ListControlsRendererTest extends TestCase
{
    public function testTheFilterMenuHasALabelledCheckboxForEachChoice(): void
    {
        $html = new ListControlsRenderer()->renderFilterMenu([
            new FilterCheckbox('ps5', 'PS5', true),
            new FilterCheckbox('base', '100% (Base) & "more"', false),
        ]);

        preg_match_all('/<input class="form-check-input" type="checkbox"( checked)? value="true" data-auto-submit\s+'
            . 'id="([^"]+)" name="([^"]+)">\s*<label class="form-check-label" for="([^"]+)">([^<]+)<\/label>/', $html, $matches);

        $this->assertSame([' checked', ''], $matches[1]);
        $this->assertSame(['filter-ps5', 'filter-base'], $matches[2]);
        $this->assertSame(['ps5', 'base'], $matches[3]);
        $this->assertSame($matches[2], $matches[4]);
        $this->assertSame(['PS5', '100% (Base) &amp; &quot;more&quot;'], $matches[5]);
    }

    public function testTheSortBoxShowsTheChosenOrder(): void
    {
        $html = new ListControlsRenderer()->renderSortBox(PlayerLogSort::cases(), PlayerLogSort::Rarity);

        $this->assertStringContainsString('<select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>', $html);
        $this->assertStringContainsString(
            '<option value="date">Date</option><option value="difficulty">Difficulty</option>'
                . '<option value="rarity" selected>Rarity</option>',
            $html
        );
    }
}
