<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class IgdbGameInfoGroup
{
    /**
     * @param list<string> $values
     */
    public function __construct(
        public string $label,
        public array $values,
    ) {
    }
}
