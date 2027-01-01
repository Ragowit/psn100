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
use RuntimeException;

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

    public function handle(AdminRequest $request): ?AdminNotice
    {
        return $request->isPost()
            ? AdminNotice::of(fn (): AdminNotice => $this->handleAction($request))
            : null;
    }

    private function handleAction(AdminRequest $request): AdminNotice
    {
        try {
            return match ($request->getPostString('action')) {
                'add' => $this->add($request),
                'edit' => $this->edit($request),
                'delete' => $this->delete($request),
                'set_mode' => $this->setMode($request),
                'deactivate' => $this->deactivate($request),
                'activate' => $this->activate($request),
                'rerun' => $this->rerun($request),
                default => throw new RuntimeException('Unknown action.'),
            };
        } catch (InvalidArgumentException $exception) {
            // The rule itself says what is wrong with it.
            throw new RuntimeException($exception->getMessage(), previous: $exception);
        }
    }

    private function add(AdminRequest $request): AdminNotice
    {
        $rule = $this->formParser->parse($request);
        $stored = $this->ruleRepository->insert($rule);
        $flagged = $this->flagService->applyRule($stored);

        return self::success(
            sprintf('Rule #%d added and applied. %s', $stored->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function edit(AdminRequest $request): AdminNotice
    {
        $existing = $this->requireRule($request);
        $rule = $this->formParser->parse($request, $existing);
        $result = $this->flagService->updateRule($rule);

        return self::success(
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

    private function delete(AdminRequest $request): AdminNotice
    {
        $rule = $this->requireRule($request);
        $unflagged = $this->flagService->deleteRule($rule);

        return self::success(
            sprintf('Rule #%d deleted. %s', $rule->id, $this->describeUnflagged($unflagged)),
            $unflagged
        );
    }

    private function setMode(AdminRequest $request): AdminNotice
    {
        $rule = $this->requireRule($request);
        $mode = CheatRuleMode::tryFrom($request->getPostString('mode'))
            ?? throw new RuntimeException('Unknown mode.');

        $result = $this->flagService->changeMode($rule, $mode);

        if ($mode === CheatRuleMode::REVIEW) {
            return self::success(
                sprintf('Rule #%d set to review. %s', $rule->id, $this->describeUnflagged($result['unflagged'])),
                $result['unflagged']
            );
        }

        return self::success(
            sprintf('Rule #%d set to auto. %s', $rule->id, $this->describeFlagged($result['flagged'])),
            $result['flagged']
        );
    }

    private function deactivate(AdminRequest $request): AdminNotice
    {
        $rule = $this->requireRule($request);
        $unflagged = $this->flagService->deactivateRule($rule);

        return self::success(
            sprintf('Rule #%d turned off. %s', $rule->id, $this->describeUnflagged($unflagged)),
            $unflagged
        );
    }

    private function activate(AdminRequest $request): AdminNotice
    {
        $rule = $this->requireRule($request);
        $flagged = $this->flagService->activateRule($rule);

        return self::success(
            sprintf('Rule #%d turned on and applied. %s', $rule->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function rerun(AdminRequest $request): AdminNotice
    {
        $rule = $this->requireRule($request);
        $flagged = $this->flagService->applyRule($rule);

        return self::success(
            sprintf('Rule #%d applied. %s', $rule->id, $this->describeFlagged($flagged)),
            $flagged
        );
    }

    private function requireRule(AdminRequest $request): CheatRule
    {
        $id = $request->getPostPositiveInt('rule_id')
            ?? throw new RuntimeException('Missing rule.');

        return $this->ruleRepository->findById($id)
            ?? throw new RuntimeException('Rule #' . $id . ' not found.');
    }

    /**
     * @param list<string> $players there can be hundreds, so their names stand on one line
     */
    private static function success(string $text, array $players): AdminNotice
    {
        return AdminNotice::success($text, $players === [] ? [] : [implode(', ', $players)]);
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
