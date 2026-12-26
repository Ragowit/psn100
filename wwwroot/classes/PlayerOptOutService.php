<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Admin\DeletePlayerService;

/**
 * Applies the opt-out and opt-in instructions players write in their About Me text.
 *
 * An opt-out is tied to the account ID, so it survives a changed online ID, and it
 * stays in force until the player asks to opt in again.
 */
final readonly class PlayerOptOutService
{
    private DeletePlayerService $deletePlayerService;

    public function __construct(
        private PDO $database,
        ?DeletePlayerService $deletePlayerService = null,
    ) {
        $this->deletePlayerService = $deletePlayerService ?? new DeletePlayerService($database);
    }

    public function isOptedOut(string $accountId): bool
    {
        $query = $this->database->prepare('SELECT 1 FROM player_opt_out WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        return $query->fetchColumn() !== false;
    }

    /**
     * Whether the player must stay off the site, given their current About Me text.
     */
    #[\NoDiscard]
    public function mustNotBeListed(string $accountId, string $aboutMe): bool
    {
        return match (PlayerOptOutMarker::fromAboutMe($aboutMe)) {
            PlayerOptOutMarker::OptOut => true,
            PlayerOptOutMarker::OptIn => false,
            null => $this->isOptedOut($accountId),
        };
    }

    /**
     * Deletes everything stored about the player and remembers the opt-out. Safe to repeat.
     */
    public function optOut(string $accountId): void
    {
        $this->deletePlayerService->deletePlayerByAccountId($accountId, optOut: true);
    }

    /**
     * Ends an opt-out once the player has a player row again. Only the opt-in text does that:
     * an admin may have opted the player out after this scan checked them.
     */
    public function completeOptIn(string $accountId, string $aboutMe): void
    {
        if (
            PlayerOptOutMarker::fromAboutMe($aboutMe) !== PlayerOptOutMarker::OptIn
            || !$this->isOptedOut($accountId)
        ) {
            return;
        }

        // Opting out and in again must not clear a flag that was set by hand. Flags set by
        // a cheat rule come back by themselves when the scan runs the rules.
        $query = $this->database->prepare(
            <<<'SQL'
            UPDATE player
            SET `status` = :flagged_status
            WHERE account_id = :account_id
                AND EXISTS (
                    SELECT 1
                    FROM player_cheat_manual_flag m
                    WHERE m.account_id = player.account_id
                )
            SQL
        );
        $query->bindValue(':flagged_status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $query = $this->database->prepare('DELETE FROM player_opt_out WHERE account_id = :account_id');
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();
    }
}
