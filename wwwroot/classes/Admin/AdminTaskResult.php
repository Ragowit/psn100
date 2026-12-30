<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PSN100\Catalog\CatalogChange;

/**
 * What the page says when an AdminTaskStream is done.
 */
final readonly class AdminTaskResult
{
    /**
     * @param string $message what has been done
     * @param list<string> $notes what a person should look at
     * @param list<CatalogChange> $changes
     */
    public function __construct(
        public string $message,
        public array $notes = [],
        public array $changes = [],
    ) {
    }
}
