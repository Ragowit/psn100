<?php

declare(strict_types=1);

require_once __DIR__ . '/CheatRule.php';

final readonly class CheatRuleRepository
{
    public function __construct(
        private PDO $database,
    ) {
    }

    /**
     * @return list<CheatRule>
     */
    #[\NoDiscard]
    public function findActive(): array
    {
        $statement = $this->database->prepare(
            'SELECT * FROM cheat_rule WHERE is_active = 1 ORDER BY label, id'
        );
        $statement->execute();

        return array_map(
            CheatRule::fromRow(...),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }
}
