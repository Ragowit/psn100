<?php

declare(strict_types=1);

namespace PSN100\Admin;

use InvalidArgumentException;
use PDO;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\CheatDetection\CheatRuleTrophyRepository;

/**
 * Handles the POST actions on admin/cheat-rules.php.
 */
final readonly class CheatRuleRequestHandler
{
    private CheatRuleFormParser $formParser;

    public function __construct(
        PDO $database,
        private CheatRuleRepository $ruleRepository,
        private CheatFlagService $flagService,
        ?CheatRuleFormParser $formParser = null,
    ) {
        $this->formParser = $formParser ?? new CheatRuleFormParser(new CheatRuleTrophyRepository($database));
    }

    public function handle(AdminRequest $request): CheatRuleAdminResult
    {
        if (!$request->isPost()) {
            return CheatRuleAdminResult::empty();
        }

        try {
            return match ($request->getPostString('action')) {
                'add' => $this->add($request),
                'edit' => $this->edit($request),
                'delete' => $this->delete($request),
                'set_mode' => $this->setMode($request),
                'deactivate' => $this->deactivate($request),
                'activate' => $this->activate($request),
                'rerun' => $this->rerun($request),
                default => CheatRuleAdminResult::error('Unknown action.'),
            };
        } catch (InvalidArgumentException $exception) {
            return CheatRuleAdminResult::error($exception->getMessage());
        }
    }

    private function add(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->formParser->parse($request);
        $stored = $this->ruleRepository->insert($rule);
        $flagged = $this->flagService->applyRule($stored);

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d added and applied. %s', $stored->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function edit(AdminRequest $request): CheatRuleAdminResult
    {
        $existing = $this->requireRule($request);
        $rule = $this->formParser->parse($request, $existing);
        $result = $this->flagService->updateRule($rule);

        return CheatRuleAdminResult::success(
            sprintf(
                'Rule #%d updated%s. %s %s',
                $rule->id,
                $existing->isActive ? ' and applied again' : '',
                $this->describeFlagged($result['flagged']),
                $this->describeUnflagged($result['unflagged'])
            ),
            [...$result['flagged'], ...$result['unflagged']]
        );
    }

    private function delete(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->requireRule($request);
        $unflagged = $this->flagService->deleteRule($rule);

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d deleted. %s', $rule->id, $this->describeUnflagged($unflagged)),
            $unflagged
        );
    }

    private function setMode(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->requireRule($request);
        $mode = CheatRuleMode::tryFrom($request->getPostString('mode'))
            ?? throw new InvalidArgumentException('Unknown mode.');

        $result = $this->flagService->changeMode($rule, $mode);

        if ($mode === CheatRuleMode::REVIEW) {
            return CheatRuleAdminResult::success(
                sprintf('Rule #%d set to review. %s', $rule->id, $this->describeUnflagged($result['unflagged'])),
                $result['unflagged']
            );
        }

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d set to auto. %s', $rule->id, $this->describeFlagged($result['flagged'])),
            $result['flagged']
        );
    }

    private function deactivate(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->requireRule($request);
        $unflagged = $this->flagService->deactivateRule($rule);

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d turned off. %s', $rule->id, $this->describeUnflagged($unflagged)),
            $unflagged
        );
    }

    private function activate(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->requireRule($request);
        $flagged = $this->flagService->activateRule($rule);

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d turned on and applied. %s', $rule->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function rerun(AdminRequest $request): CheatRuleAdminResult
    {
        $rule = $this->requireRule($request);
        $flagged = $this->flagService->applyRule($rule);

        return CheatRuleAdminResult::success(
            sprintf('Rule #%d applied. %s', $rule->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function requireRule(AdminRequest $request): CheatRule
    {
        $id = $request->getPostPositiveInt('rule_id')
            ?? throw new InvalidArgumentException('Missing rule.');

        return $this->ruleRepository->findById($id)
            ?? throw new InvalidArgumentException('Rule #' . $id . ' not found.');
    }

    /**
     * @param list<string> $players
     */
    private function describeFlagged(array $players): string
    {
        return sprintf('%d player(s) newly flagged.', count($players));
    }

    /**
     * @param list<string> $players
     */
    private function describeUnflagged(array $players): string
    {
        return sprintf('%d player(s) unflagged and queued for a rescan.', count($players));
    }
}
