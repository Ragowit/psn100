<?php

declare(strict_types=1);

use PSN100\BootstrapAssets;
use PSN100\CheatDetection\CheatDetectionDryRunService;
use PSN100\CheatDetection\CheatFinding;
use PSN100\Html;
use PSN100\PlayerUrlBuilder;

require_once __DIR__ . '/bootstrap.php';

$dryRunService = new CheatDetectionDryRunService($database);
$report = $dryRunService->createReport();

$gameLink = static function (CheatFinding $finding) use ($utility): ?string {
    if ($finding->gameId === null) {
        return null;
    }

    $slug = $finding->gameId . '-' . $utility->slugify($finding->gameName);

    return PlayerUrlBuilder::gamePlayerPath($slug, $finding->onlineId) . '?sort=date';
};

$sections = [
    ['Would be flagged (matched by an auto rule, not flagged today)', $report->wouldBeFlagged],
    ['Needs review (matched only by review rules, not flagged today)', $report->needsReview],
    ['Already flagged and matched by a rule', $report->alreadyFlagged],
];
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Cheat Detection (dry run)</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a>

            <h1 class="h3 mt-3">Cheat detection (dry run)</h1>
            <p>
                This page only reads data. It runs the <?= count($report->rules); ?> active rules in
                <code>cheat_rule</code> and compares the result with who is flagged today. No player is changed.
                Auto rules flag their matches after every scan and when a rule is changed on
                <a href="/admin/cheat-rules.php">Cheat Rules</a>, so "Would be flagged" is normally empty.
            </p>

            <ul>
                <li>Would be flagged: <?= count($report->wouldBeFlagged); ?></li>
                <li>Needs review: <?= count($report->needsReview); ?></li>
                <li>Already flagged and matched: <?= count($report->alreadyFlagged); ?></li>
                <li>Flagged without any matching rule (would be kept as manual):
                    <?= count($report->flaggedWithoutFinding); ?></li>
            </ul>

            <?php foreach ($sections as [$title, $results]) : ?>
                <details class="mt-3"<?= $results !== [] && $title === $sections[0][0] ? ' open' : ''; ?>>
                    <summary class="h5"><?= Html::escape($title); ?> (<?= count($results); ?>)</summary>
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th scope="col">Player</th>
                                <th scope="col">Game</th>
                                <th scope="col">Rule</th>
                                <th scope="col">Mode</th>
                                <th scope="col">Evidence</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($results as $result) : ?>
                                <?php foreach ($result->findings as $index => $finding) : ?>
                                    <?php $link = $gameLink($finding); ?>
                                    <tr>
                                        <td>
                                            <?php if ($index === 0) : ?>
                                                <a href="<?=
                                                    Html::escape(PlayerUrlBuilder::playerPath($result->onlineId));
                                                ?>">
                                                    <?= Html::escape($result->onlineId); ?>
                                                </a>
                                                (<?= $result->accountId; ?>)
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($link !== null) : ?>
                                                <a href="<?= Html::escape($link); ?>"><?=
                                                    Html::escape($finding->gameName);
                                                ?></a>
                                            <?php else : ?>
                                                <?= Html::escape($finding->gameName); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= Html::escape($finding->rule->label); ?>:
                                            <?= Html::escape($finding->rule->describe()); ?></td>
                                        <td><?= Html::escape($finding->rule->mode->value); ?></td>
                                        <td><?= Html::escape($finding->describeEvidence()); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </details>
            <?php endforeach; ?>

            <details class="mt-3">
                <summary class="h5">Flagged without any matching rule
                    (<?= count($report->flaggedWithoutFinding); ?>)</summary>
                <?php foreach ($report->flaggedWithoutFinding as $player) : ?>
                    <a href="<?= Html::escape(PlayerUrlBuilder::playerPath($player['online_id'])); ?>">
                        <?= Html::escape($player['online_id']); ?>
                    </a>
                    (<?= $player['account_id']; ?>)<br>
                <?php endforeach; ?>
            </details>

            <details class="mt-3">
                <summary class="h5">Rules (<?= count($report->rules); ?>)</summary>
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Label</th>
                            <th scope="col">Game ID</th>
                            <th scope="col">Rule</th>
                            <th scope="col">Mode</th>
                            <th scope="col">Matches</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($report->rules as $rule) : ?>
                            <tr>
                                <td><?= $rule->id; ?></td>
                                <td><?= Html::escape($rule->label); ?></td>
                                <td><?= Html::escape($rule->npCommunicationId); ?></td>
                                <td><?= Html::escape($rule->describe()); ?></td>
                                <td><?= Html::escape($rule->mode->value); ?></td>
                                <td><?= $report->getMatchCount($rule); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </details>
        </div>
    </body>
</html>
