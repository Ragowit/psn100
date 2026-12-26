<?php

declare(strict_types=1);

namespace PSN100;

use PDO;
use PSN100\Game\GamePlayerProgress;

final readonly class GamePlayerProgressService
{
    public function __construct(private PDO $database)
    {
    }

    /**
     * Private players are reported as missing, so pages that show a named player's progress
     * can't be used to see what their profile hides. Private cheaters keep the cheater status, so
     * for them only private_since tells.
     */
    public function getPlayerAccountId(string $onlineId): ?string
    {
        $onlineId = trim($onlineId);

        if ($onlineId === '') {
            return null;
        }

        $query = $this->database->prepare(
            <<<'SQL'
            SELECT
                account_id
            FROM
                player
            WHERE
                online_id = :online_id
                AND status <> :private_status
                AND private_since IS NULL
            SQL
        );
        $query->bindValue(':private_status', PlayerStatus::PRIVATE_PROFILE->value, PDO::PARAM_INT);
        $query->bindValue(':online_id', $onlineId, PDO::PARAM_STR);
        $query->execute();

        $accountId = $query->fetchColumn();

        if ($accountId === false) {
            return null;
        }

        return (string) $accountId;
    }

    public function getGamePlayer(string $npCommunicationId, string $accountId): ?GamePlayerProgress
    {
        // Cast the parameter in MySQL to keep comparisons exact for BIGINT UNSIGNED.
        $accountIdParameter = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'CAST(:account_id AS UNSIGNED)'
            : ':account_id';
        $query = $this->database->prepare(
            <<<SQL
            SELECT
                np_communication_id,
                account_id,
                bronze,
                silver,
                gold,
                platinum,
                progress
            FROM
                trophy_title_player
            WHERE
                np_communication_id = :np_communication_id
                AND account_id = {$accountIdParameter}
            SQL
        );
        $query->bindValue(':np_communication_id', $npCommunicationId, PDO::PARAM_STR);
        // Account IDs are stored as BIGINT UNSIGNED. Bind as string to avoid
        // truncating larger values when PHP integers overflow.
        $query->bindValue(':account_id', $accountId, PDO::PARAM_STR);
        $query->execute();

        $gamePlayer = $query->fetch(PDO::FETCH_ASSOC);

        if (!is_array($gamePlayer)) {
            return null;
        }

        return GamePlayerProgress::fromArray($gamePlayer);
    }
}
