<?php

declare(strict_types=1);

namespace PSN100\CheatDetection;

use InvalidArgumentException;
use PDO;
use PSN100\Psn100Logger;
use RuntimeException;
use Throwable;

/**
 * Applies cheat rules: stores findings, flags players matched by an auto rule,
 * and unflags players again when the only rule that flagged them is turned off.
 */
final readonly class CheatFlagService
{
    private CheatRuleRepository $ruleRepository;
    private CheatDetectionService $detectionService;
    private CheatFindingRepository $findingRepository;
    private PlayerCheatFlagRepository $flagRepository;

    public function __construct(
        private PDO $database,
        private Psn100Logger $logger,
        ?CheatRuleRepository $ruleRepository = null,
        ?CheatDetectionService $detectionService = null,
        ?CheatFindingRepository $findingRepository = null,
        ?PlayerCheatFlagRepository $flagRepository = null,
    ) {
        $this->ruleRepository = $ruleRepository ?? new CheatRuleRepository($database);
        $this->detectionService = $detectionService ?? new CheatDetectionService($database, $this->ruleRepository);
        $this->findingRepository = $findingRepository ?? new CheatFindingRepository($database);
        $this->flagRepository = $flagRepository ?? new PlayerCheatFlagRepository($database);
    }

    /**
     * Re-checks one player against all active rules, e.g. after a scan.
     * Never unflags: a player whose data stopped matching keeps their status.
     *
     * @return bool True when the player was flagged by this call.
     */
    public function checkPlayer(int $accountId): bool
    {
        $findings = $this->detectionService->detect($accountId);

        return $this->inTransaction(function () use ($accountId, $findings): bool {
            $findings = $this->withCurrentRules($findings);
            $this->findingRepository->replaceForAccount($accountId, $findings);

            return $this->flagAutoMatches($findings) !== [];
        });
    }

    /**
     * Runs one rule against all players and flags new auto matches.
     *
     * @return list<string> Online ids flagged by this call.
     */
    public function applyRule(CheatRule $rule): array
    {
        if (!$rule->isActive) {
            throw new InvalidArgumentException('Rule ' . $rule->id . ' is not active.');
        }

        $findings = $this->detectionService->detectForRule($rule);

        return $this->inTransaction(function () use ($rule, $findings): array {
            $current = $this->ruleRepository->lockForShare([$rule->id])[$rule->id] ?? null;
            if ($current === null || !$current->isActive || !$current->hasSameDefinition($rule)) {
                // Turned off, deleted or edited while the rule was running: write nothing.
                return [];
            }

            $findings = $this->withCurrentRules($findings);
            $this->findingRepository->replaceForRule($current, $findings);

            return $this->flagAutoMatches($findings);
        });
    }

    /**
     * Runs every active rule against all players.
     *
     * @return list<string> Online ids flagged by this call.
     */
    public function applyAllRules(): array
    {
        $flagged = [];
        foreach ($this->ruleRepository->findActive() as $rule) {
            array_push($flagged, ...$this->applyRule($rule));
        }

        return $flagged;
    }

    /**
     * Players who would be unflagged if the rule were turned off or set to review.
     *
     * @return list<array{account_id: int, online_id: string}>
     */
    #[\NoDiscard]
    public function previewRelease(CheatRule $rule): array
    {
        if (!$rule->isActive || $rule->mode !== CheatRuleMode::AUTO) {
            return [];
        }

        return $this->findingRepository->findPlayersOnlyFlaggedByRule($rule->id);
    }

    /**
     * Turns a rule off, removes its findings and unflags players it alone had flagged.
     *
     * @return list<string> Online ids unflagged by this call.
     */
    public function deactivateRule(CheatRule $rule): array
    {
        return $this->inTransaction(function () use ($rule): array {
            // Lock first so running checks, re-runs and other rule changes finish
            // before deciding which players to release.
            $rule = $this->ruleRepository->lockAllAndFind($rule->id) ?? $rule;
            // Only an active auto rule can have flagged anyone.
            $released = $rule->isActive && $rule->mode === CheatRuleMode::AUTO
                ? $this->releasePlayers($rule, 'turned off')
                : [];
            $this->findingRepository->deleteForRule($rule->id);
            $this->ruleRepository->updateActive($rule->id, false);
            $this->logger->log(sprintf('Cheat detection: rule #%d (%s) turned off.', $rule->id, $rule->label));

            return $released;
        });
    }

    /**
     * Turns a rule back on and applies it.
     *
     * @return list<string> Online ids flagged by this call.
     */
    public function activateRule(CheatRule $rule): array
    {
        $this->ruleRepository->updateActive($rule->id, true);
        $this->logger->log(sprintf('Cheat detection: rule #%d (%s) turned on.', $rule->id, $rule->label));

        return $this->applyRule($this->requireRule($rule->id));
    }

    /**
     * Saves a changed rule definition and applies it from scratch: its old
     * findings are replaced by what the new definition matches. Players this
     * rule alone had flagged and who no longer match are unflagged. Mode and
     * on/off state stay as they are.
     *
     * @return array{flagged: list<string>, unflagged: list<string>}
     */
    public function updateRule(CheatRule $rule): array
    {
        // Run the (slow) detection before taking any lock, as applyRule() does.
        // Detect even for an inactive rule: it may be turned on before the lock,
        // and the findings are only used if it is active by then.
        $findings = $this->detectionService->detectForRule($rule);

        return $this->inTransaction(function () use ($rule, $findings): array {
            $current = $this->ruleRepository->lockAllAndFind($rule->id)
                ?? throw new InvalidArgumentException('Rule #' . $rule->id . ' not found.');
            $updated = $rule->withState($current->mode, $current->isActive);

            $candidates = $current->isActive && $current->mode === CheatRuleMode::AUTO
                ? $this->findingRepository->findPlayersOnlyFlaggedByRule($current->id)
                : [];

            $this->ruleRepository->update($updated);
            $this->findingRepository->deleteForRule($updated->id);

            $flagged = [];
            $stillMatched = [];
            if ($updated->isActive) {
                $findings = array_map(
                    static fn(CheatFinding $finding): CheatFinding => $finding->withRule($updated),
                    $findings
                );
                $this->findingRepository->replaceForRule($updated, $findings);
                $flagged = $this->flagAutoMatches($findings);

                if ($updated->mode === CheatRuleMode::AUTO) {
                    foreach ($findings as $finding) {
                        $stillMatched[$finding->accountId] = true;
                    }
                }
            }

            $unflagged = $this->releaseCandidates(
                $updated,
                array_values(array_filter(
                    $candidates,
                    static fn(array $player): bool => !isset($stillMatched[$player['account_id']])
                )),
                'edited'
            );

            $this->logger->log(sprintf(
                'Cheat detection: rule #%d (%s) edited: %s.',
                $updated->id,
                $updated->label,
                $updated->describe()
            ));

            return ['flagged' => $flagged, 'unflagged' => $unflagged];
        });
    }

    /**
     * Deletes a rule and its findings, and unflags players it alone had flagged.
     *
     * @return list<string> Online ids unflagged by this call.
     */
    public function deleteRule(CheatRule $rule): array
    {
        return $this->inTransaction(function () use ($rule): array {
            $current = $this->ruleRepository->lockAllAndFind($rule->id);
            if ($current === null) {
                // Already deleted by another request.
                return [];
            }

            $released = $current->isActive && $current->mode === CheatRuleMode::AUTO
                ? $this->releasePlayers($current, 'deleted')
                : [];
            $this->findingRepository->deleteForRule($current->id);
            $this->ruleRepository->delete($current->id);
            $this->logger->log(sprintf(
                'Cheat detection: rule #%d (%s) deleted: %s.',
                $current->id,
                $current->label,
                $current->describe()
            ));

            return $released;
        });
    }

    /**
     * Switches a rule between auto and review. Going to review unflags players the
     * rule alone had flagged; going to auto flags its matches.
     *
     * @return array{flagged: list<string>, unflagged: list<string>}
     */
    public function changeMode(CheatRule $rule, CheatRuleMode $mode): array
    {
        if ($rule->mode === $mode) {
            return ['flagged' => [], 'unflagged' => []];
        }

        if ($mode === CheatRuleMode::REVIEW) {
            $unflagged = $this->inTransaction(function () use ($rule): array {
                $rule = $this->ruleRepository->lockAllAndFind($rule->id) ?? $rule;
                $released = $rule->isActive && $rule->mode === CheatRuleMode::AUTO
                    ? $this->releasePlayers($rule, 'set to review')
                    : [];
                $this->ruleRepository->updateMode($rule->id, CheatRuleMode::REVIEW);

                return $released;
            });
            $this->logger->log(sprintf('Cheat detection: rule #%d (%s) set to review.', $rule->id, $rule->label));

            return ['flagged' => [], 'unflagged' => $unflagged];
        }

        $promoted = $this->inTransaction(function () use ($rule): bool {
            $current = $this->ruleRepository->lockAllAndFind($rule->id);
            if ($current === null || $current->mode !== CheatRuleMode::REVIEW) {
                // Already promoted by another request: its findings are flag provenance now.
                return false;
            }

            // Review findings never flagged anyone and may be outdated; start over.
            $this->findingRepository->deleteForRule($rule->id);
            $this->ruleRepository->updateMode($rule->id, CheatRuleMode::AUTO);

            return true;
        });

        if (!$promoted) {
            return ['flagged' => [], 'unflagged' => []];
        }

        $this->logger->log(sprintf('Cheat detection: rule #%d (%s) set to auto.', $rule->id, $rule->label));
        $updated = $this->requireRule($rule->id);

        return [
            'flagged' => $updated->isActive ? $this->applyRule($updated) : [],
            'unflagged' => [],
        ];
    }

    /**
     * Flags a player by hand. Rules being turned off never unflag such a player.
     */
    public function flagManually(int $accountId, string $note = ''): void
    {
        $this->inTransaction(function () use ($accountId, $note): void {
            $this->flagRepository->flag($accountId);
            $this->flagRepository->markManual($accountId, $note);
        });
    }

    /**
     * One-time setup: applies all rules, then marks flagged players that no rule
     * explains as manually flagged.
     *
     * @return array{flagged: list<string>, manual: int}
     */
    public function backfill(): array
    {
        $flagged = $this->applyAllRules();
        $manual = $this->inTransaction(
            fn(): int => $this->flagRepository->markUnmatchedFlaggedPlayersAsManual(
                'Flagged before automatic cheat detection'
            )
        );

        return ['flagged' => $flagged, 'manual' => $manual];
    }

    /**
     * Re-reads the rules behind the findings under a shared lock and keeps only
     * findings whose rule is still active and unedited, using its current mode. A rule turned
     * off or set to review meanwhile therefore cannot flag anyone afterwards.
     *
     * @param list<CheatFinding> $findings
     * @return list<CheatFinding>
     */
    private function withCurrentRules(array $findings): array
    {
        $current = $this->ruleRepository->lockForShare(
            array_map(static fn(CheatFinding $finding): int => $finding->rule->id, $findings)
        );

        $result = [];
        foreach ($findings as $finding) {
            $rule = $current[$finding->rule->id] ?? null;
            if ($rule === null || !$rule->isActive || !$rule->hasSameDefinition($finding->rule)) {
                // Turned off, deleted or edited after detection: the finding may be stale.
                continue;
            }

            $result[] = $rule === $finding->rule ? $finding : $finding->withRule($rule);
        }

        return $result;
    }

    /**
     * @param list<CheatFinding> $findings
     * @return list<string>
     */
    private function flagAutoMatches(array $findings): array
    {
        $flagged = [];

        foreach ($findings as $finding) {
            if ($finding->rule->mode !== CheatRuleMode::AUTO || isset($flagged[$finding->accountId])) {
                continue;
            }

            if ($this->flagRepository->flag($finding->accountId)) {
                $flagged[$finding->accountId] = $finding->onlineId;
                $this->logger->log(sprintf(
                    'Cheat detection: flagged %s (%d) by rule #%d (%s): %s',
                    $finding->onlineId,
                    $finding->accountId,
                    $finding->rule->id,
                    $finding->rule->label,
                    $finding->describeEvidence()
                ));
            }
        }

        return array_values($flagged);
    }

    /**
     * @return list<string>
     */
    private function releasePlayers(CheatRule $rule, string $reason): array
    {
        return $this->releaseCandidates(
            $rule,
            $this->findingRepository->findPlayersOnlyFlaggedByRule($rule->id),
            $reason
        );
    }

    /**
     * @param list<array{account_id: int, online_id: string}> $players
     * @return list<string>
     */
    private function releaseCandidates(CheatRule $rule, array $players, string $reason): array
    {
        $released = [];

        foreach ($players as $player) {
            if ($this->flagRepository->unflag($player['account_id'], $player['online_id'])) {
                $released[] = $player['online_id'];
                $this->logger->log(sprintf(
                    'Cheat detection: unflagged %s (%d), rule #%d (%s) was %s.',
                    $player['online_id'],
                    $player['account_id'],
                    $rule->id,
                    $rule->label,
                    $reason
                ));
            }
        }

        return $released;
    }

    private function requireRule(int $id): CheatRule
    {
        return $this->ruleRepository->findById($id)
            ?? throw new RuntimeException('Cheat rule ' . $id . ' not found.');
    }

    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     */
    private function inTransaction(callable $operation): mixed
    {
        if ($this->database->inTransaction()) {
            return $operation();
        }

        $this->database->beginTransaction();

        try {
            $result = $operation();
            $this->database->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }
}
