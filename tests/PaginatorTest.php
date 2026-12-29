<?php

declare(strict_types=1);

use PSN100\Paginator;

final class PaginatorTest extends TestCase
{
    public function testCalculatesValuesForMiddlePage(): void
    {
        $paginator = new Paginator(2, 55, 10);

        $this->assertSame(2, $paginator->getCurrentPage());
        $this->assertSame(10, $paginator->getLimit());
        $this->assertSame(55, $paginator->getTotalCount());
        $this->assertSame(6, $paginator->getLastPage());
        $this->assertSame(10, $paginator->getOffset());
        $this->assertSame(11, $paginator->getRangeStart());
        $this->assertSame(20, $paginator->getRangeEnd());
    }

    public function testRequestedPageIsClampedWithinValidRange(): void
    {
        $paginator = new Paginator(99, 12, 5);

        $this->assertSame(3, $paginator->getLastPage());
        $this->assertSame(3, $paginator->getCurrentPage());
        $this->assertSame(11, $paginator->getRangeStart());
        $this->assertSame(12, $paginator->getRangeEnd());
    }

    public function testHandlesRequestedPageBelowOne(): void
    {
        $paginator = new Paginator(-5, 20, 7);

        $this->assertSame(1, $paginator->getCurrentPage());
        $this->assertSame(7, $paginator->getLimit());
        $this->assertSame(3, $paginator->getLastPage());
        $this->assertSame(1, $paginator->getRangeStart());
        $this->assertSame(7, $paginator->getRangeEnd());
    }

    public function testHandlesEmptyOrInvalidTotalCount(): void
    {
        $paginator = new Paginator(1, -10, 0);

        $this->assertSame(1, $paginator->getCurrentPage());
        $this->assertSame(0, $paginator->getTotalCount());
        $this->assertSame(1, $paginator->getLimit());
        $this->assertSame(1, $paginator->getLastPage());
        $this->assertSame(0, $paginator->getRangeStart());
        $this->assertSame(0, $paginator->getRangeEnd());
        $this->assertSame(0, $paginator->getOffset());
    }

    public function testLastPageUsesExactIntegerArithmetic(): void
    {
        $paginator = new Paginator(1, PHP_INT_MAX, 3);

        $this->assertSame(intdiv(PHP_INT_MAX, 3) + 1, $paginator->getLastPage());
    }

    public function testLastPageRangeAvoidsIntegerOverflow(): void
    {
        $paginator = new Paginator(PHP_INT_MAX, PHP_INT_MAX, 3);

        $this->assertSame(intdiv(PHP_INT_MAX, 3) + 1, $paginator->getCurrentPage());
        $this->assertSame(PHP_INT_MAX - 1, $paginator->getOffset());
        $this->assertSame(PHP_INT_MAX, $paginator->getRangeStart());
        $this->assertSame(PHP_INT_MAX, $paginator->getRangeEnd());
    }
}
