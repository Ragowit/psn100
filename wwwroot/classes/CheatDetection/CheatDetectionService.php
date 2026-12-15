<?php

declare(strict_types=1);

require_once __DIR__ . '/CheatFinding.php';
require_once __DIR__ . '/CheatRuleQueryBuilder.php';
require_once __DIR__ . '/CheatRuleRepository.php';

/**
 * Runs the active cheat rules against trophy data. Read-only: it never changes
 * a player's status.
 */
final readonly class CheatDetectionService
{
    private CheatRuleRepository $ruleRepository;
    private CheatRuleQueryBuilder $queryBuilder;

    public function __construct(
        private PDO $database,
        ?CheatRuleRepository $ruleRepository = null,
        ?CheatRuleQueryBuilder $queryBuilder = null,
    ) {
        $this->ruleRepository = $ruleRepository ?? new CheatRuleRepository($database);
        $this->queryBuilder = $queryBuilder ?? new CheatRuleQueryBuilder(
            (string) $database->getAttribute(PDO::ATTR_DRIVER_NAME)
        );
    }

    /**
     * Runs every active rule, for all players or for a single account.
     *
     * @return list<CheatFinding>
     */
    #[\NoDiscard]
    public function detect(?int $accountId = null): array
    {
        $findings = [];
        $rules = $accountId === null
            ? $this->ruleRepository->findActive()
            : $this->ruleRepository->findActiveForAccount($accountId);

        foreach ($rules as $rule) {
            array_push($findings, ...$this->detectForRule($rule, $accountId));
        }

        return $findings;
    }

    /**
     * @return list<CheatFinding>
     */
    #[\NoDiscard]
    public function detectForRule(CheatRule $rule, ?int $accountId = null): array
    {
        $query = $this->queryBuilder->build($rule, $accountId);
        $statement = $this->database->prepare($query->sql);

        foreach ($query->parameters as $name => [$value, $type]) {
            $statement->bindValue($name, $value, $type);
        }

        $statement->execute();

        return array_map(
            static fn(array $row): CheatFinding => CheatFinding::fromRow($rule, $row),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }
}
