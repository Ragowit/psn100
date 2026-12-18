<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use PDO;

/**
 * Translates between trophy ids (what admins see) and the game + order id that
 * cheat rules store.
 */
final readonly class CheatRuleTrophyRepository
{
    private const string SELECT = <<<'SQL'
        SELECT
            t.id,
            t.np_communication_id,
            t.order_id,
            t.name,
            tt.name AS game_name
        FROM
            trophy t
        JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
        SQL;

    public function __construct(
        private PDO $database,
    ) {
    }

    #[\NoDiscard]
    public function findById(int $trophyId): ?CheatRuleTrophy
    {
        $statement = $this->database->prepare(self::SELECT . ' WHERE t.id = :id');
        $statement->bindValue(':id', $trophyId, PDO::PARAM_INT);
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? CheatRuleTrophy::fromRow($row) : null;
    }

    /**
     * The trophies every rule points at.
     *
     * @return array<int, array<int, CheatRuleTrophy>> rule id => order id => trophy
     */
    #[\NoDiscard]
    public function findForAllRules(): array
    {
        $statement = $this->database->prepare(
            <<<'SQL'
            SELECT
                r.id AS rule_id,
                t.id,
                t.np_communication_id,
                t.order_id,
                t.name,
                tt.name AS game_name
            FROM
                cheat_rule r
            JOIN trophy t ON
                t.np_communication_id = r.np_communication_id
                AND (t.order_id = r.order_id OR t.order_id = r.second_order_id)
            JOIN trophy_title tt ON tt.np_communication_id = t.np_communication_id
            SQL
        );
        $statement->execute();

        $trophies = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $trophy = CheatRuleTrophy::fromRow($row);
            $trophies[(int) $row['rule_id']][$trophy->orderId] = $trophy;
        }

        return $trophies;
    }
}
