<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

/**
 * A trophy as the cheat rule admin shows it: admins pick trophies by their id,
 * rules store the game and the trophy's order id.
 */
final readonly class CheatRuleTrophy
{
    public function __construct(
        public int $id,
        public string $npCommunicationId,
        public int $orderId,
        public string $name,
        public string $gameName,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    #[\NoDiscard]
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            npCommunicationId: (string) $row['np_communication_id'],
            orderId: (int) $row['order_id'],
            name: (string) $row['name'],
            gameName: (string) $row['game_name'],
        );
    }
}
