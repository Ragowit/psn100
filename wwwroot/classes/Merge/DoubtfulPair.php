<?php

declare(strict_types=1);

namespace PSN100\Merge;

/**
 * Two connected trophies that don't look like they are the same, while one of them looks like another trophy.
 */
final readonly class DoubtfulPair
{
    public function __construct(
        public int $childOrderId,
        public int $parentOrderId,
        /** The parent's trophy that looks like the child's, if there is one. */
        public ?int $likelyParentOrderId,
        /** The child's trophy that looks like the parent's, if there is one. */
        public ?int $likelyChildOrderId,
    ) {
    }
}
