<?php

declare(strict_types=1);

namespace PSN100;

/**
 * Renders the links between the pages of a list, in the style of Bootstrap.
 */
final readonly class PaginationRenderer
{
    /**
     * @param array<string, string> $filterParameters what the list is filtered by, which every link keeps
     */
    #[\NoDiscard]
    public function render(Paginator $paginator, array $filterParameters, string $ariaLabel): string
    {
        $pagination = new Pagination($paginator->getCurrentPage(), $paginator->getLastPage());
        $buildUrl = static fn (int $page): string
            => '?' . http_build_query([...$filterParameters, 'page' => $page]);

        $html = '<nav aria-label="' . Html::escape($ariaLabel) . '">';
        $html .= '<ul class="pagination justify-content-center">';

        foreach ($pagination->buildItems() as $item) {
            $html .= $item->render($buildUrl);
        }

        $html .= '</ul>';
        $html .= '</nav>';

        return $html;
    }

    /**
     * The end of a list: which rows the page shows, such as 51-100 of 1,234, and the links between the pages.
     *
     * @param array<string, string> $filterParameters what the list is filtered by, which every link keeps
     */
    #[\NoDiscard]
    public function renderListFooter(Paginator $paginator, array $filterParameters, string $ariaLabel): string
    {
        $range = sprintf(
            '%d-%d of %s',
            $paginator->getRangeStart(),
            $paginator->getRangeEnd(),
            number_format($paginator->getTotalCount())
        );

        return <<<HTML
            <div class="row">
                <div class="col-12">
                    <p class="text-center">{$range}</p>
                </div>
                <div class="col-12">
                    {$this->render($paginator, $filterParameters, $ariaLabel)}
                </div>
            </div>
            HTML;
    }
}
