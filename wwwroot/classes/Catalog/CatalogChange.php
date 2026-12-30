<?php

declare(strict_types=1);

namespace PSN100\Catalog;

/**
 * A value that an update changes, for a person to read. The page for rescans gets it as JSON.
 */
final readonly class CatalogChange
{
    public function __construct(
        /** What has changed, e.g. a trophy with its name and group. */
        public string $context,
        public string $field,
        public ?string $previous,
        public ?string $current,
    ) {
    }
}
