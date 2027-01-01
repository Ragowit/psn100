<?php

declare(strict_types=1);

namespace PSN100\Admin;

use PDO;
use PSN100\CheatDetection\PlayerCheatFlagRepository;
use PSN100\DatabaseTransaction;
use RuntimeException;

final readonly class CheaterService
{
    private PlayerCheatFlagRepository $flags;

    public function __construct(private PDO $database)
    {
        $this->flags = new PlayerCheatFlagRepository($database);
    }

    /**
     * Flags a player by hand. Manual flags are kept when a cheat rule is turned off.
     *
     * @throws RuntimeException when there is no such player
     */
    public function markPlayerAsCheater(string $onlineId): void
    {
        $query = $this->database->prepare('SELECT account_id FROM player WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
        $accountId = $query->fetchColumn();

        if ($accountId === false) {
            throw new RuntimeException('Player not found.');
        }

        DatabaseTransaction::run($this->database, function () use ($accountId): void {
            $this->flags->flag((int) $accountId);
            $this->flags->markManual((int) $accountId, 'Flagged in admin/cheater.php');
        });
    }
}
