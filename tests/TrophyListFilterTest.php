<?php

declare(strict_types=1);

use PSN100\TrophyListFilter;

final class TrophyListFilterTest extends TestCase
{
    public function testFromPageNormalizesPageToMinimumOfOne(): void
    {
        $zeroPageFilter = TrophyListFilter::fromPage(0);
        $negativePageFilter = TrophyListFilter::fromPage(-10);

        $this->assertSame(1, $zeroPageFilter->getPage());
        $this->assertSame(1, $negativePageFilter->getPage());
    }

    public function testFromArrayParsesNumericPageValues(): void
    {
        $filter = TrophyListFilter::fromArray(['page' => '3']);

        $this->assertSame(3, $filter->getPage());
    }

    public function testFromArrayDefaultsToFirstPageWhenInvalid(): void
    {
        $filter = TrophyListFilter::fromArray(['page' => 'not-a-number']);

        $this->assertSame(1, $filter->getPage());
    }

    public function testWithPageNormalizesPageParameter(): void
    {
        $filter = TrophyListFilter::fromPage(2);

        $this->assertSame(['page' => 5], $filter->withPage(5));
        $this->assertSame(['page' => 1], $filter->withPage(0));
    }
}
