<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\CheatRuleFormValues;
use PSN100\Admin\CheatRuleRequestHandler;
use PSN100\BootstrapAssets;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRule;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\CheatDetection\CheatRuleTrophyRepository;
use PSN100\CheatDetection\CheatRuleType;
use PSN100\Html;
use PSN100\PlayerUrlBuilder;
use PSN100\Psn100Logger;

require_once __DIR__ . '/bootstrap.php';

$ruleRepository = new CheatRuleRepository($database);
$trophyRepository = new CheatRuleTrophyRepository($database);
$findingRepository = new CheatFindingRepository($database);
$flagService = new CheatFlagService($database, new Psn100Logger($database));
$requestHandler = new CheatRuleRequestHandler($database, $ruleRepository, $flagService);

$request = AdminRequest::fromGlobals($_SERVER ?? [], $_POST ?? []);
$result = $requestHandler->handle($request);
$postedAction = $request->isPost() ? $request->getPostString('action') : '';
$formFailed = $result->errorMessage !== null && in_array($postedAction, ['add', 'edit'], true);

$previewRule = null;
$previewChange = null;
$previewPlayers = [];
$previewId = filter_var($_GET['preview'] ?? null, FILTER_VALIDATE_INT);
$previewChangeInput = $_GET['change'] ?? null;
$previewChanges = ['deactivate', 'review', 'delete'];
if (!$request->isPost() && is_int($previewId) && in_array($previewChangeInput, $previewChanges, true)) {
    $previewRule = $ruleRepository->findById($previewId);
    if ($previewRule !== null) {
        $previewChange = $previewChangeInput;
        $previewPlayers = $flagService->previewRelease($previewRule);
    }
}

$rules = $ruleRepository->findAll();
$findingCounts = $findingRepository->countByRule();
$trophiesByRule = $trophyRepository->findForAllRules();

// The edit form: opened with ?edit=<id>, or shown again with the sent values when saving failed.
$editRule = null;
$editValues = null;
if ($formFailed && $postedAction === 'edit') {
    $editId = $request->getPostPositiveInt('rule_id');
    $editRule = $editId === null ? null : $ruleRepository->findById($editId);
    $editValues = $editRule === null ? null : CheatRuleFormValues::fromRequest($request);
} elseif (!$request->isPost()) {
    $editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
    $editRule = is_int($editId) ? $ruleRepository->findById($editId) : null;
    $editValues = $editRule === null
        ? null
        : CheatRuleFormValues::fromRule($editRule, $trophiesByRule[$editRule->id] ?? []);
}

$addFailed = $formFailed && $postedAction === 'add';
$addValues = $addFailed ? CheatRuleFormValues::fromRequest($request) : new CheatRuleFormValues();

$ruleTypes = [
    CheatRuleType::UNOBTAINABLE->value => 'Unobtainable trophy (optionally within dates)',
    CheatRuleType::PAIR_TIMING->value => 'Two trophies: too fast / wrong order',
    CheatRuleType::AFTER_MARKER->value => 'Too many trophies after a marker trophy',
];

/**
 * Renders the add or edit form. $editRule is null for the add form.
 */
$renderRuleForm = static function (CheatRuleFormValues $values, ?CheatRule $editRule) use ($ruleTypes): void {
    $selected = static fn(bool $isSelected): string => $isSelected ? ' selected' : '';
    $fieldId = static fn(string $name): string => ($editRule === null ? 'add_' : 'edit_') . $name;
    ?>
    <form method="post" action="/admin/cheat-rules.php" autocomplete="off" class="mt-2 col-lg-6">
        <?php AdminBootstrap::renderCsrfField(); ?>
        <?php if ($editRule === null) : ?>
            <input type="hidden" name="action" value="add">
        <?php else : ?>
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="rule_id" value="<?= $editRule->id; ?>">
        <?php endif; ?>

        <label class="form-label" for="<?= $fieldId('rule_type'); ?>">Type</label>
        <select name="rule_type" id="<?= $fieldId('rule_type'); ?>" class="form-select form-select-sm mb-2">
            <?php foreach ($ruleTypes as $value => $text) : ?>
                <option value="<?= Html::escape($value); ?>"<?= $selected($values->ruleType === $value); ?>><?=
                    Html::escape($text);
                ?></option>
            <?php endforeach; ?>
        </select>

        <?php if ($editRule === null) : ?>
            <label class="form-label" for="<?= $fieldId('mode'); ?>">Mode</label>
            <select name="mode" id="<?= $fieldId('mode'); ?>" class="form-select form-select-sm mb-2">
                <option value="review"<?= $selected($values->mode !== 'auto'); ?>>Review (only record matches)</option>
                <option value="auto"<?= $selected($values->mode === 'auto'); ?>>Auto (flag matches)</option>
            </select>
        <?php else : ?>
            <p class="mb-2">
                Mode: <strong><?= $editRule->isActive ? Html::escape($editRule->mode->value) : 'off'; ?></strong>
                <small class="text-body-secondary">(change it with the buttons in the list)</small>
            </p>
        <?php endif; ?>

        <label class="form-label" for="<?= $fieldId('trophy_id'); ?>">Trophy ID (first trophy / marker; the
            number in the trophy page URL, e.g. /trophy/<strong>12345</strong>-name)</label>
        <input type="number" name="trophy_id" id="<?= $fieldId('trophy_id'); ?>" min="1"
            value="<?= Html::escape($values->trophyId); ?>" class="form-control form-control-sm mb-2" required>

        <label class="form-label" for="<?= $fieldId('label'); ?>">Label (optional, defaults to the game
            name)</label>
        <input type="text" name="label" id="<?= $fieldId('label'); ?>" maxlength="255"
            value="<?= Html::escape($values->label); ?>" class="form-control form-control-sm mb-2">

        <fieldset class="border rounded p-2 mb-2">
            <legend class="fs-6">Unobtainable only</legend>
            <label class="form-label" for="<?= $fieldId('earned_from'); ?>">Earned from (inclusive,
                YYYY-MM-DD[ HH:MM:SS])</label>
            <input type="text" name="earned_from" id="<?= $fieldId('earned_from'); ?>"
                value="<?= Html::escape($values->earnedFrom); ?>" class="form-control form-control-sm mb-2">
            <label class="form-label" for="<?= $fieldId('earned_before'); ?>">Earned before (exclusive)</label>
            <input type="text" name="earned_before" id="<?= $fieldId('earned_before'); ?>"
                value="<?= Html::escape($values->earnedBefore); ?>" class="form-control form-control-sm">
        </fieldset>

        <fieldset class="border rounded p-2 mb-2">
            <legend class="fs-6">Pair timing only: diff = time(second) − time(first)</legend>
            <label class="form-label" for="<?= $fieldId('second_trophy_id'); ?>">Second trophy ID (same
                game)</label>
            <input type="number" name="second_trophy_id" id="<?= $fieldId('second_trophy_id'); ?>" min="1"
                value="<?= Html::escape($values->secondTrophyId); ?>" class="form-control form-control-sm mb-2">
            <div class="form-check mb-2">
                <input type="checkbox" name="absolute_difference" value="1" id="<?= $fieldId('absolute_difference'); ?>"
                    class="form-check-input"<?= $values->absoluteDifference ? ' checked' : ''; ?>>
                <label for="<?= $fieldId('absolute_difference'); ?>" class="form-check-label">Use absolute
                    difference (order does not matter)</label>
            </div>
            <label class="form-label" for="<?= $fieldId('min_seconds'); ?>">Min seconds (matches when diff ≥
                min)</label>
            <input type="number" name="min_seconds" id="<?= $fieldId('min_seconds'); ?>"
                value="<?= Html::escape($values->minSeconds); ?>" class="form-control form-control-sm mb-2">
            <label class="form-label" for="<?= $fieldId('max_seconds'); ?>">Max seconds (matches when diff ≤ max;
                0 = wrong order or same second)</label>
            <input type="number" name="max_seconds" id="<?= $fieldId('max_seconds'); ?>"
                value="<?= Html::escape($values->maxSeconds); ?>" class="form-control form-control-sm">
        </fieldset>

        <fieldset class="border rounded p-2 mb-2">
            <legend class="fs-6">After marker only</legend>
            <label class="form-label" for="<?= $fieldId('min_count'); ?>">Min number of other trophies earned at
                or after the marker</label>
            <input type="number" name="min_count" id="<?= $fieldId('min_count'); ?>" min="1" max="65535"
                value="<?= Html::escape($values->minCount); ?>" class="form-control form-control-sm">
        </fieldset>

        <label class="form-label" for="<?= $fieldId('note'); ?>">Note / source</label>
        <textarea name="note" id="<?= $fieldId('note'); ?>" rows="2" class="form-control form-control-sm mb-2"><?=
            Html::escape($values->note);
        ?></textarea>

        <?php if ($editRule === null) : ?>
            <button type="submit" class="btn btn-primary btn-sm">Add and apply</button>
        <?php else : ?>
            <button type="submit" class="btn btn-primary btn-sm">Save<?=
                $editRule->isActive ? ' and apply again' : '';
            ?></button>
            <a href="/admin/cheat-rules.php" class="btn btn-secondary btn-sm">Cancel</a>
        <?php endif; ?>
    </form>
    <?php
};
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Cheat Rules</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h3 mt-3">Cheat rules</h1>
            <p>
                Active <strong>auto</strong> rules flag matching players automatically, both here and after every scan.
                <strong>Review</strong> rules only record matches (see <a href="/admin/cheat-detection.php">Cheat
                    Detection</a>).
                Turning a rule off or setting it to review unflags players that only this rule had flagged,
                unless they were flagged by hand.
            </p>

            <?php if ($result->successMessage !== null) : ?>
                <div class="alert alert-success">
                    <?= Html::escape($result->successMessage); ?>
                    <?php if ($result->players !== []) : ?>
                        <br><?= Html::escape(implode(', ', $result->players)); ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($result->errorMessage !== null) : ?>
                <div class="alert alert-danger"><?= Html::escape($result->errorMessage); ?></div>
            <?php endif; ?>

            <?php if ($previewRule !== null) : ?>
                <div class="border border-warning rounded p-3 mb-4">
                    <h2 class="h5">
                        <?= match ($previewChange) {
                            'deactivate' => 'Turn off',
                            'delete' => 'Delete',
                            default => 'Set to review',
                        }; ?>
                        rule #<?= $previewRule->id; ?>: <?= Html::escape($previewRule->label); ?>
                        (<?= Html::escape($previewRule->describe()); ?>)
                    </h2>
                    <?php if ($previewChange === 'delete') : ?>
                        <p>The rule and its findings are removed for good. To keep it for later, turn it off
                            instead.</p>
                    <?php endif; ?>
                    <p><?= count($previewPlayers); ?> player(s) will be unflagged and queued for a rescan:</p>
                    <p>
                        <?php foreach ($previewPlayers as $player) : ?>
                            <a href="<?= Html::escape(PlayerUrlBuilder::playerPath($player['online_id'])); ?>"><?=
                                Html::escape($player['online_id']);
                            ?></a>
                        <?php endforeach; ?>
                    </p>
                    <form method="post" action="/admin/cheat-rules.php" class="d-inline">
                        <?php AdminBootstrap::renderCsrfField(); ?>
                        <input type="hidden" name="rule_id" value="<?= $previewRule->id; ?>">
                        <?php if ($previewChange === 'deactivate') : ?>
                            <input type="hidden" name="action" value="deactivate">
                            <button type="submit" class="btn btn-warning btn-sm">Confirm: turn off</button>
                        <?php elseif ($previewChange === 'delete') : ?>
                            <input type="hidden" name="action" value="delete">
                            <button type="submit" class="btn btn-danger btn-sm">Confirm: delete permanently</button>
                        <?php else : ?>
                            <input type="hidden" name="action" value="set_mode">
                            <input type="hidden" name="mode" value="review">
                            <button type="submit" class="btn btn-warning btn-sm">Confirm: set to review</button>
                        <?php endif; ?>
                    </form>
                    <a href="/admin/cheat-rules.php" class="btn btn-secondary btn-sm">Cancel</a>
                </div>
            <?php endif; ?>

            <?php if ($editRule !== null && $editValues !== null) : ?>
                <div class="border border-info rounded p-3 mb-4">
                    <h2 class="h5">Edit rule #<?= $editRule->id; ?>: <?= Html::escape($editRule->label); ?></h2>
                    <?php if ($editRule->isActive && $editRule->mode === CheatRuleMode::AUTO) : ?>
                        <p class="mb-0">Saving applies the rule again. Players only this rule had flagged who no
                            longer match are unflagged and queued for a rescan.</p>
                    <?php endif; ?>
                    <?php $renderRuleForm($editValues, $editRule); ?>
                </div>
            <?php endif; ?>

            <details class="mb-4"<?= $addFailed ? ' open' : ''; ?>>
                <summary class="h5">Add rule</summary>
                <?php $renderRuleForm($addValues, null); ?>
            </details>

            <table class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Label</th>
                        <th scope="col">Game ID</th>
                        <th scope="col">Rule</th>
                        <th scope="col">Mode</th>
                        <th scope="col">Players</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rules as $rule) : ?>
                        <tr<?= $rule->isActive ? '' : ' class="text-body-secondary"'; ?>>
                            <td><?= $rule->id; ?></td>
                            <td>
                                <?= Html::escape($rule->label); ?>
                                <?php if ($rule->note !== '') : ?>
                                    <br><small class="text-body-secondary"><?= Html::escape($rule->note); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= Html::escape($rule->npCommunicationId); ?></td>
                            <td>
                                <?= Html::escape($rule->describe()); ?>
                                <?php $orderIds = array_filter([$rule->orderId, $rule->secondOrderId], is_int(...)); ?>
                                <?php foreach ($orderIds as $orderId) : ?>
                                    <?php $trophy = $trophiesByRule[$rule->id][$orderId] ?? null; ?>
                                    <br><small class="text-body-secondary">#<?= $orderId; ?>:
                                        <?php if ($trophy === null) : ?>
                                            trophy not found
                                        <?php else : ?>
                                            <a href="/trophy/<?= $trophy->id; ?>"><?=
                                                Html::escape($trophy->name);
                                            ?></a>
                                            (ID <?= $trophy->id; ?>)
                                        <?php endif; ?>
                                    </small>
                                <?php endforeach; ?>
                            </td>
                            <td><?= $rule->isActive ? Html::escape($rule->mode->value) : 'off'; ?></td>
                            <td><?= $findingCounts[$rule->id] ?? 0; ?></td>
                            <td class="text-nowrap">
                                <?php if ($rule->isActive) : ?>
                                    <?php if ($rule->mode === CheatRuleMode::AUTO) : ?>
                                        <a href="/admin/cheat-rules.php?preview=<?= $rule->id; ?>&amp;change=review"
                                            class="btn btn-outline-secondary btn-sm">Set to review…</a>
                                    <?php else : ?>
                                        <form method="post" action="/admin/cheat-rules.php" class="d-inline">
                                            <?php AdminBootstrap::renderCsrfField(); ?>
                                            <input type="hidden" name="action" value="set_mode">
                                            <input type="hidden" name="mode" value="auto">
                                            <input type="hidden" name="rule_id" value="<?= $rule->id; ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Set to
                                                auto</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="/admin/cheat-rules.php" class="d-inline">
                                        <?php AdminBootstrap::renderCsrfField(); ?>
                                        <input type="hidden" name="action" value="rerun">
                                        <input type="hidden" name="rule_id" value="<?= $rule->id; ?>">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm">Re-run</button>
                                    </form>
                                    <a href="/admin/cheat-rules.php?preview=<?= $rule->id; ?>&amp;change=deactivate"
                                        class="btn btn-outline-warning btn-sm">Turn off…</a>
                                <?php else : ?>
                                    <form method="post" action="/admin/cheat-rules.php" class="d-inline">
                                        <?php AdminBootstrap::renderCsrfField(); ?>
                                        <input type="hidden" name="action" value="activate">
                                        <input type="hidden" name="rule_id" value="<?= $rule->id; ?>">
                                        <button type="submit" class="btn btn-outline-secondary btn-sm">Turn on</button>
                                    </form>
                                <?php endif; ?>
                                <a href="/admin/cheat-rules.php?edit=<?= $rule->id; ?>"
                                    class="btn btn-outline-primary btn-sm">Edit</a>
                                <a href="/admin/cheat-rules.php?preview=<?= $rule->id; ?>&amp;change=delete"
                                    class="btn btn-outline-danger btn-sm">Delete…</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </body>
</html>
