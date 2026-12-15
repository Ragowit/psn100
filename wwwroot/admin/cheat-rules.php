<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\CheatRuleRequestHandler;
use PSN100\BootstrapAssets;
use PSN100\CheatDetection\CheatFindingRepository;
use PSN100\CheatDetection\CheatFlagService;
use PSN100\CheatDetection\CheatRuleMode;
use PSN100\CheatDetection\CheatRuleRepository;
use PSN100\Html;
use PSN100\PlayerUrlBuilder;
use PSN100\Psn100Logger;

require_once __DIR__ . '/bootstrap.php';

$ruleRepository = new CheatRuleRepository($database);
$findingRepository = new CheatFindingRepository($database);
$flagService = new CheatFlagService($database, new Psn100Logger($database));
$requestHandler = new CheatRuleRequestHandler($database, $ruleRepository, $flagService);

$result = $requestHandler->handle(AdminRequest::fromGlobals($_SERVER ?? [], $_POST ?? []));

$previewRule = null;
$previewChange = null;
$previewPlayers = [];
$previewId = filter_var($_GET['preview'] ?? null, FILTER_VALIDATE_INT);
$previewChangeInput = $_GET['change'] ?? null;
if (is_int($previewId) && in_array($previewChangeInput, ['deactivate', 'review'], true)) {
    $previewRule = $ruleRepository->findById($previewId);
    if ($previewRule !== null) {
        $previewChange = $previewChangeInput;
        $previewPlayers = $flagService->previewRelease($previewRule);
    }
}

$rules = $ruleRepository->findAll();
$findingCounts = $findingRepository->countByRule();
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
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
                        <?= $previewChange === 'deactivate' ? 'Turn off' : 'Set to review'; ?>
                        rule #<?= $previewRule->id; ?>: <?= Html::escape($previewRule->label); ?>
                        (<?= Html::escape($previewRule->describe()); ?>)
                    </h2>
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
                        <?php else : ?>
                            <input type="hidden" name="action" value="set_mode">
                            <input type="hidden" name="mode" value="review">
                            <button type="submit" class="btn btn-warning btn-sm">Confirm: set to review</button>
                        <?php endif; ?>
                    </form>
                    <a href="/admin/cheat-rules.php" class="btn btn-secondary btn-sm">Cancel</a>
                </div>
            <?php endif; ?>

            <details class="mb-4">
                <summary class="h5">Add rule</summary>
                <form method="post" action="/admin/cheat-rules.php" autocomplete="off" class="mt-2 col-lg-6">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                    <input type="hidden" name="action" value="add">

                    <label class="form-label">Type</label>
                    <select name="rule_type" class="form-select form-select-sm mb-2">
                        <option value="unobtainable">Unobtainable trophy (optionally within dates)</option>
                        <option value="pair_timing">Two trophies: too fast / wrong order</option>
                        <option value="after_marker">Too many trophies after a marker trophy</option>
                    </select>

                    <label class="form-label">Mode</label>
                    <select name="mode" class="form-select form-select-sm mb-2">
                        <option value="review" selected>Review (only record matches)</option>
                        <option value="auto">Auto (flag matches)</option>
                    </select>

                    <label class="form-label">Game ID (np_communication_id, e.g. NPWR00481_00)</label>
                    <input type="text" name="np_communication_id" maxlength="12" class="form-control form-control-sm
                        mb-2" required>

                    <label class="form-label">Label (game, and trophies for pair rules)</label>
                    <input type="text" name="label" maxlength="255" class="form-control form-control-sm mb-2" required>

                    <label class="form-label">Trophy order id (first trophy / marker)</label>
                    <input type="number" name="order_id" min="0" class="form-control form-control-sm mb-2" required>

                    <fieldset class="border rounded p-2 mb-2">
                        <legend class="fs-6">Unobtainable only</legend>
                        <label class="form-label">Earned from (inclusive, YYYY-MM-DD[ HH:MM:SS])</label>
                        <input type="text" name="earned_from" class="form-control form-control-sm mb-2">
                        <label class="form-label">Earned before (exclusive)</label>
                        <input type="text" name="earned_before" class="form-control form-control-sm">
                    </fieldset>

                    <fieldset class="border rounded p-2 mb-2">
                        <legend class="fs-6">Pair timing only: diff = time(second) − time(first)</legend>
                        <label class="form-label">Second trophy order id</label>
                        <input type="number" name="second_order_id" min="0" class="form-control form-control-sm mb-2">
                        <div class="form-check mb-2">
                            <input type="checkbox" name="absolute_difference" value="1" id="absolute_difference"
                                class="form-check-input">
                            <label for="absolute_difference" class="form-check-label">Use absolute difference (order
                                does not matter)</label>
                        </div>
                        <label class="form-label">Min seconds (matches when diff ≥ min)</label>
                        <input type="number" name="min_seconds" class="form-control form-control-sm mb-2">
                        <label class="form-label">Max seconds (matches when diff ≤ max; 0 = wrong order or same
                            second)</label>
                        <input type="number" name="max_seconds" class="form-control form-control-sm">
                    </fieldset>

                    <fieldset class="border rounded p-2 mb-2">
                        <legend class="fs-6">After marker only</legend>
                        <label class="form-label">Min number of other trophies earned at or after the marker</label>
                        <input type="number" name="min_count" min="1" class="form-control form-control-sm">
                    </fieldset>

                    <label class="form-label">Note / source</label>
                    <textarea name="note" rows="2" class="form-control form-control-sm mb-2"></textarea>

                    <button type="submit" class="btn btn-primary btn-sm">Add and apply</button>
                </form>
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
                            <td><?= Html::escape($rule->describe()); ?></td>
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
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </body>
</html>
