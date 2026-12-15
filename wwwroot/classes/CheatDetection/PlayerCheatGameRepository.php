<?php

declare(strict_types=1);

require_once __DIR__ . '/PlayerCheatGame.php';

/**
 * Looks up the games behind a player's flag, for the public profile page.
 */
final readonly class PlayerCheatGameRepository
{
    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * Games with a finding from an active auto rule, i.e. the rules that keep the player flagged.
     *
     * @return list<PlayerCheatGame>
     */
    public function findForAccount(int $accountId): array
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            SELECT DISTINCT
                f.np_communication_id,
                tt.id AS game_id,
                tt.name AS game_name
            FROM player_cheat_finding f
            JOIN cheat_rule r ON r.id = f.rule_id
            LEFT JOIN trophy_title tt ON tt.np_communication_id = f.np_communication_id
            WHERE f.account_id = :account_id
                AND r.is_active = 1
                AND r.mode = 'auto'
            ORDER BY game_name, f.np_communication_id
            SQL
        );
        $statement->bindValue(':account_id', $accountId, PDO::PARAM_INT);
        $statement->execute();

        $games = [];
        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            $npCommunicationId = (string) $row['np_communication_id'];
            $games[] = new PlayerCheatGame(
                $npCommunicationId,
                $row['game_id'] === null ? null : (int) $row['game_id'],
                $row['game_name'] === null ? $npCommunicationId : (string) $row['game_name'],
            );
        }

        return $games;
    }
}
