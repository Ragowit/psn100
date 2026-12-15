<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PlayerStatus;

require_once __DIR__ . '/../PlayerStatus.php';

/**
 * One rule matching one player, with the trophy data that triggered it.
 */
final readonly class CheatFinding
{
    public function __construct(
        public CheatRule $rule,
        public int $accountId,
        public string $onlineId,
        public PlayerStatus $playerStatus,
        public ?int $gameId,
        public string $gameName,
        public ?string $firstEarnedDate,
        public ?string $secondEarnedDate,
        public ?int $trophyCount,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(CheatRule $rule, array $row): self
    {
        return new self(
            rule: $rule,
            accountId: (int) $row['account_id'],
            onlineId: (string) $row['online_id'],
            playerStatus: PlayerStatus::fromValue((int) $row['status']),
            gameId: $row['game_id'] === null ? null : (int) $row['game_id'],
            gameName: (string) ($row['game_name'] ?? $rule->label),
            firstEarnedDate: self::nullableString($row['first_earned_date'] ?? null),
            secondEarnedDate: self::nullableString($row['second_earned_date'] ?? null),
            trophyCount: isset($row['trophy_count']) ? (int) $row['trophy_count'] : null,
        );
    }

    #[\NoDiscard]
    public function withRule(CheatRule $rule): self
    {
        return new self(
            $rule,
            $this->accountId,
            $this->onlineId,
            $this->playerStatus,
            $this->gameId,
            $this->gameName,
            $this->firstEarnedDate,
            $this->secondEarnedDate,
            $this->trophyCount,
        );
    }

    /**
     * Short evidence text, e.g. "#33 at 2020-01-01 10:00:00, #34 at 2020-01-01 10:00:05".
     */
    #[\NoDiscard]
    public function describeEvidence(): string
    {
        return match ($this->rule->type) {
            CheatRuleType::UNOBTAINABLE => sprintf(
                '#%d at %s',
                $this->rule->orderId,
                $this->firstEarnedDate ?? 'unknown date'
            ),
            CheatRuleType::PAIR_TIMING => sprintf(
                '#%d at %s, #%d at %s',
                $this->rule->orderId,
                $this->firstEarnedDate ?? 'unknown date',
                (int) $this->rule->secondOrderId,
                $this->secondEarnedDate ?? 'unknown date'
            ),
            CheatRuleType::AFTER_MARKER => sprintf(
                '#%d at %s, followed by %d trophies',
                $this->rule->orderId,
                $this->firstEarnedDate ?? 'unknown date',
                (int) $this->trophyCount
            ),
        };
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
