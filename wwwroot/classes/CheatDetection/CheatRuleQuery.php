<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

/**
 * A prepared SQL statement and its bound values for one rule.
 */
final readonly class CheatRuleQuery
{
    /**
     * @param array<string, array{0: int|string, 1: int}> $parameters name => [value, PDO::PARAM_*]
     */
    public function __construct(
        public string $sql,
        public array $parameters,
    ) {
    }
}
