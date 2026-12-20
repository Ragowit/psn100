<?php

declare(strict_types=1);

namespace PSN100\Igdb;

final readonly class IgdbGameRelation
{
    public function __construct(
        public IgdbRelation $relation,
        public int $entityId,
        public string $entityName,
    ) {
    }
}
