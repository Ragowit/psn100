<?php

declare(strict_types=1);

namespace PSN100;

/**
 * The orders that a list can have. The value is the one of the query parameter "sort".
 */
interface ListSort extends \BackedEnum
{
    /**
     * What the "Sort by" box calls the order.
     */
    public function getLabel(): string;
}
