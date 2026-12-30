<?php

declare(strict_types=1);

namespace PSN100;

/**
 * A checkbox in the "Filter" menu above a list.
 */
final readonly class FilterCheckbox
{
    /**
     * @param string $name of the query parameter, which is "true" when the box is checked
     */
    public function __construct(
        public string $name,
        public string $label,
        public bool $isChecked,
    ) {
    }
}
