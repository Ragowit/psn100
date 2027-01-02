<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PSN100\PlayerStatus;

/**
 * All findings for one player, together with their current status.
 */
final readonly class CheatDetectionPlayerResult
{
    /**
     * @param list<CheatFinding> $findings
     */
    public function __construct(
        public int $accountId,
        public string $onlineId,
        public PlayerStatus $status,
        public array $findings,
    ) {
    }

    public function isFlagged(): bool
    {
        return $this->status->isFlagged();
    }

    public function hasAutoFinding(): bool
    {
        foreach ($this->findings as $finding) {
            if ($finding->rule->mode === CheatRuleMode::AUTO) {
                return true;
            }
        }

        return false;
    }
}
