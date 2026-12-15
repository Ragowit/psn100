<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use PDO;
use Throwable;
use PSN100\CheatDetection\PlayerCheatFlagRepository;

require_once __DIR__ . '/../PlayerStatus.php';

final readonly class CheaterService
{
    private PlayerCheatFlagRepository $flagRepository;

    public function __construct(
        private PDO $database,
        ?PlayerCheatFlagRepository $flagRepository = null,
    ) {
        $this->flagRepository = $flagRepository ?? new PlayerCheatFlagRepository($database);
    }

    /**
     * Flags a player by hand. Manual flags are kept when a cheat rule is turned off.
     */
    public function markPlayerAsCheater(string $onlineId): void
    {
        if ($onlineId === '') {
            throw new InvalidArgumentException('Online ID cannot be empty.');
        }

        $query = $this->database->prepare('SELECT account_id FROM player WHERE online_id = :online_id');
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();
        $accountId = $query->fetchColumn();

        if ($accountId === false) {
            throw new InvalidArgumentException('Player not found.');
        }

        $this->database->beginTransaction();

        try {
            $this->flagRepository->flag((int) $accountId);
            $this->flagRepository->markManual((int) $accountId, 'Flagged in admin/cheater.php');

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }
}
