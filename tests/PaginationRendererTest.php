<?php

declare(strict_types=1);

use PSN100\PaginationRenderer;
use PSN100\Paginator;

final class PaginationRendererTest extends TestCase
{
    public function testRendersLinksThatKeepTheFilter(): void
    {
        $html = new PaginationRenderer()->render(
            new Paginator(2, 40, 10),
            ['sort' => 'name', 'search' => '<active>'],
            'Browse > players'
        );

        $this->assertStringContainsString('<nav aria-label="Browse &gt; players">', $html);
        $this->assertStringContainsString('<ul class="pagination justify-content-center">', $html);

        foreach ([1, 2, 3, 4] as $page) {
            $this->assertStringContainsString("href=\"?sort=name&amp;search=%3Cactive%3E&amp;page={$page}\"", $html);
        }
    }

    public function testListFooterTellsWhichRowsThePageShows(): void
    {
        $renderer = new PaginationRenderer();
        $footers = [
            '51-100 of 1,234' => new Paginator(2, 1234, 50),
            '1201-1234 of 1,234' => new Paginator(99, 1234, 50),
            '0-0 of 0' => new Paginator(1, 0, 50),
        ];

        foreach ($footers as $range => $paginator) {
            $html = $renderer->renderListFooter($paginator, [], 'Players');

            $this->assertStringContainsString("<p class=\"text-center\">{$range}</p>", $html);
            $this->assertStringContainsString($renderer->render($paginator, [], 'Players'), $html);
        }
    }
}
