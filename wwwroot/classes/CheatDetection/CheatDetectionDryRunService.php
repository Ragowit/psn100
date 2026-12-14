<?php

declare(strict_types=1);

require_once __DIR__ . '/CheatDetectionDryRunReport.php';
require_once __DIR__ . '/CheatDetectionService.php';
require_once __DIR__ . '/CheatRuleRepository.php';
require_once __DIR__ . '/../PlayerStatus.php';

final readonly class CheatDetectionDryRunService
{
    private CheatRuleRepository $ruleRepository;
    private CheatDetectionService $detectionService;

    public function __construct(
        private PDO $database,
        ?CheatRuleRepository $ruleRepository = null,
        ?CheatDetectionService $detectionService = null,
    ) {
        $this->ruleRepository = $ruleRepository ?? new CheatRuleRepository($database);
        $this->detectionService = $detectionService ?? new CheatDetectionService($database, $this->ruleRepository);
    }

    #[\NoDiscard]
    public function createReport(): CheatDetectionDryRunReport
    {
        $isMysql = $this->database->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($isMysql) {
            $this->database->exec('START TRANSACTION READ ONLY');
        }

        try {
            $report = $this->buildReport();
        } catch (Throwable $exception) {
            if ($isMysql) {
                $this->database->exec('ROLLBACK');
            }

            throw $exception;
        }

        if ($isMysql) {
            $this->database->exec('COMMIT');
        }

        return $report;
    }

    private function buildReport(): CheatDetectionDryRunReport
    {
        $rules = $this->ruleRepository->findActive();

        /** @var array<int, list<CheatFinding>> $findingsByAccount */
        $findingsByAccount = [];
        $matchCountByRuleId = [];

        foreach ($rules as $rule) {
            $findings = $this->detectionService->detectForRule($rule);
            $matchCountByRuleId[$rule->id] = count($findings);

            foreach ($findings as $finding) {
                $findingsByAccount[$finding->accountId][] = $finding;
            }
        }

        $wouldBeFlagged = [];
        $needsReview = [];
        $alreadyFlagged = [];

        foreach ($findingsByAccount as $accountId => $findings) {
            $first = $findings[0];
            $result = new CheatDetectionPlayerResult($accountId, $first->onlineId, $first->playerStatus, $findings);

            if ($result->isFlagged()) {
                $alreadyFlagged[] = $result;
            } elseif ($result->hasAutoFinding()) {
                $wouldBeFlagged[] = $result;
            } else {
                $needsReview[] = $result;
            }
        }

        $flaggedWithoutFinding = array_values(array_filter(
            $this->fetchFlaggedPlayers(),
            static fn(array $player): bool => !isset($findingsByAccount[$player['account_id']])
        ));

        return new CheatDetectionDryRunReport(
            $rules,
            self::sortByOnlineId($wouldBeFlagged),
            self::sortByOnlineId($needsReview),
            self::sortByOnlineId($alreadyFlagged),
            $flaggedWithoutFinding,
            $matchCountByRuleId,
        );
    }

    /**
     * @return list<array{account_id: int, online_id: string}>
     */
    private function fetchFlaggedPlayers(): array
    {
        $statement = $this->database->prepare(
            'SELECT account_id, online_id FROM player WHERE status = :status ORDER BY online_id'
        );
        $statement->bindValue(':status', PlayerStatus::FLAGGED->value, PDO::PARAM_INT);
        $statement->execute();

        return array_map(
            static fn(array $row): array => [
                'account_id' => (int) $row['account_id'],
                'online_id' => (string) $row['online_id'],
            ],
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * @param list<CheatDetectionPlayerResult> $results
     * @return list<CheatDetectionPlayerResult>
     */
    private static function sortByOnlineId(array $results): array
    {
        usort(
            $results,
            static fn(CheatDetectionPlayerResult $a, CheatDetectionPlayerResult $b): int => strcasecmp($a->onlineId, $b->onlineId)
        );

        return $results;
    }
}
