<?php

declare(strict_types=1);

use PSN100\Admin\IgdbStatusService;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\Igdb\IgdbAutoMatcher;
use PSN100\Igdb\IgdbLinkSource;
use PSN100\Igdb\IgdbMatchResult;
use PSN100\RouteName;
use PSN100\Slug;
use PSN100\StaticAsset;

require_once __DIR__ . '/bootstrap.php';

$statusService = new IgdbStatusService($database);
$now = $statusService->now();
$summary = $statusService->summary();

$resultFilter = isset($_GET['result']) && is_string($_GET['result']) && ctype_digit($_GET['result'])
    ? IgdbMatchResult::tryFrom((int) $_GET['result'])
    : null;
$attempts = $statusService->recentAttempts($resultFilter);
$logEntries = $statusService->recentLogEntries();

$resultLabels = [
    IgdbMatchResult::Linked->value => ['Linked', 'text-bg-success'],
    IgdbMatchResult::NoMatch->value => ['No match', 'text-bg-secondary'],
    IgdbMatchResult::Ambiguous->value => ['Several matches', 'text-bg-warning'],
    IgdbMatchResult::Rejected->value => ['Match rejected before', 'text-bg-danger'],
];
$sourceLabels = [
    IgdbLinkSource::Admin->value => 'by an admin',
    IgdbLinkSource::Automatic->value => 'automatically',
    IgdbLinkSource::Suggestion->value => 'from visitor suggestions',
];

$renderTime = static function (?DateTimeImmutable $time) use ($now): string {
    if ($time === null) {
        return '<span class="text-body-secondary">never</span>';
    }

    $minutes = intdiv(max(0, $now->getTimestamp() - $time->getTimestamp()), 60);
    $age = match (true) {
        $minutes < 1 => 'just now',
        $minutes < 120 => $minutes . ' min ago',
        $minutes < 2880 => intdiv($minutes, 60) . ' h ago',
        default => intdiv($minutes, 1440) . ' days ago',
    };

    return '<time class="js-localized-datetime" datetime="' . Html::escape($time->format(DATE_ATOM)) . '">'
        . Html::escape($time->format('Y-m-d H:i')) . ' UTC</time>'
        . ' <span class="text-body-secondary">(' . $age . ')</span>';
};

$isStale = $summary->lastRunFinishedAt === null
    || $summary->lastRunFinishedAt < $now->modify('-' . IgdbStatusService::STALE_AFTER_MINUTES . ' minutes');
$hasRecentFailure = $summary->lastFailureAt !== null && $summary->lastFailureAt > $now->modify('-1 hour');
$runsPerHour = intdiv(60, IgdbStatusService::RUN_INTERVAL_MINUTES);
$queueHours = (int) ceil($summary->matchQueue() / (IgdbAutoMatcher::BATCH_SIZE * $runsPerHour));
$retryDays = (new DateTimeImmutable('@0'))->add(new DateInterval(IgdbAutoMatcher::RETRY_INTERVAL))->getTimestamp()
    / 86400;
?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ IGDB Status</title>
        <script src="<?= Html::escape(StaticAsset::url('/js/localized-date-formatter.js')); ?>" defer></script>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h4">IGDB Status</h1>
            <p class="text-body-secondary">
                What the IGDB cron job (every <?= IgdbStatusService::RUN_INTERVAL_MINUTES; ?> minutes) has done:
                automatic matching, links and refreshes. Read-only; open visitor suggestions are handled on
                <a href="/admin/igdb.php">IGDB Suggestions</a>.
            </p>

            <ul class="nav nav-tabs mb-3">
                <li class="nav-item">
                    <a class="nav-link active" aria-current="page" href="/admin/igdb-status.php">Overview</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="/admin/igdb-unlinked.php">Not linked
                        (<?= number_format($summary->unlinkedLists()); ?>)</a>
                </li>
            </ul>

            <?php if ($isStale) { ?>
                <div class="alert alert-warning" role="alert">
                    The IGDB cron job has not finished a run in the last
                    <?= IgdbStatusService::STALE_AFTER_MINUTES; ?> minutes. It may be retrying a failing step or
                    not running at all; see the log below.
                </div>
            <?php } ?>
            <?php if ($hasRecentFailure) { ?>
                <div class="alert alert-danger" role="alert">
                    A step failed in the last hour and is being retried: <?= $renderTime($summary->lastFailureAt); ?>
                    <br><code><?= Html::escape((string) $summary->lastFailureMessage); ?></code>
                </div>
            <?php } ?>

            <div class="row g-3 mb-4">
                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-header">Cron job</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-6">Last finished run</dt>
                                <dd class="col-6"><?= $renderTime($summary->lastRunFinishedAt); ?></dd>
                                <dt class="col-6">Daily refresh of changed games</dt>
                                <dd class="col-6"><?= $renderTime($summary->lastChangedRefreshAt); ?></dd>
                                <dt class="col-6">Weekly full refresh</dt>
                                <dd class="col-6"><?= $renderTime($summary->lastFullRefreshAt); ?></dd>
                                <dt class="col-6">Last failed step</dt>
                                <dd class="col-6 mb-0"><?= $renderTime($summary->lastFailureAt); ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-header">Trophy lists (not merged)</div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-7">Trophy lists</dt>
                                <dd class="col-5"><?= number_format($summary->trophyLists); ?></dd>
                                <dt class="col-7">Linked to IGDB</dt>
                                <dd class="col-5"><?= number_format($summary->linkedLists()); ?></dd>
                                <?php foreach ($sourceLabels as $source => $sourceLabel) { ?>
                                    <dt class="col-7 fw-normal ps-4"><?= Html::escape($sourceLabel); ?></dt>
                                    <dd class="col-5"><?= number_format($summary->linksBySource[$source] ?? 0); ?></dd>
                                <?php } ?>
                                <dt class="col-7">Not linked</dt>
                                <dd class="col-5"><?= number_format($summary->unlinkedLists()); ?></dd>
                                <dt class="col-7">Links to a game IGDB no longer has</dt>
                                <dd class="col-5"><?= number_format($summary->missingOnIgdb); ?></dd>
                                <dt class="col-7">IGDB games stored</dt>
                                <dd class="col-5"><?= number_format($summary->igdbGames); ?></dd>
                                <dt class="col-7 fw-normal ps-4">with a PlayStation Store link</dt>
                                <dd class="col-5 mb-0"><?= number_format($summary->igdbGamesWithStoreLink); ?></dd>
                            </dl>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-header">Automatic matching</div>
                        <div class="card-body">
                            <dl class="row">
                                <dt class="col-7">Never tried</dt>
                                <dd class="col-5"><?= number_format($summary->neverTried); ?></dd>
                                <dt class="col-7">Due for another try</dt>
                                <dd class="col-5"><?= number_format($summary->dueForRetry); ?></dd>
                                <dt class="col-7">Tried in the last <?= (int) $retryDays; ?> days</dt>
                                <dd class="col-5"><?= number_format($summary->waitingForRetry); ?></dd>
                                <dt class="col-7">Skipped: open visitor suggestion</dt>
                                <dd class="col-5"><?= number_format($summary->withOpenSubmission); ?></dd>
                            </dl>
                            <p class="small text-body-secondary">
                                <?= IgdbAutoMatcher::BATCH_SIZE; ?> lists per run, so the
                                <?= number_format($summary->matchQueue()); ?> waiting lists take about
                                <?= $queueHours; ?> h. Lists without a safe match are tried again after
                                <?= (int) $retryDays; ?> days.
                            </p>
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Latest result</th>
                                        <th class="text-end">Lists</th>
                                        <th class="text-end">Last 24 h</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($resultLabels as $result => [$resultLabel, $badgeClass]) { ?>
                                        <tr>
                                            <td><span class="badge <?= $badgeClass; ?>"><?=
                                                Html::escape($resultLabel);
                                            ?></span></td>
                                            <td class="text-end"><?=
                                                number_format($summary->attemptsByResult[$result] ?? 0);
                                            ?></td>
                                            <td class="text-end"><?=
                                                number_format($summary->recentAttemptsByResult[$result] ?? 0);
                                            ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <h2 class="h5">Latest automatic match attempts</h2>
            <div class="mb-2">
                <a class="btn btn-sm <?= $resultFilter === null ? 'btn-primary' : 'btn-outline-secondary'; ?>"
                    href="/admin/igdb-status.php">All</a>
                <?php foreach ($resultLabels as $result => [$resultLabel]) { ?>
                    <a class="btn btn-sm <?=
                        $resultFilter?->value === $result ? 'btn-primary' : 'btn-outline-secondary';
                    ?>" href="/admin/igdb-status.php?result=<?= $result; ?>"><?= Html::escape($resultLabel); ?></a>
                <?php } ?>
            </div>
            <?php if ($attempts === []) { ?>
                <p>No attempts yet.</p>
            <?php } else { ?>
                <table class="table table-sm align-middle mb-4">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Trophy list</th>
                            <th>Result</th>
                            <th class="text-end">IGDB hits</th>
                            <th>Linked IGDB game now</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attempts as $attempt) { ?>
                            <?php
                            [$resultLabel, $badgeClass] = $resultLabels[$attempt->result->value];
                            $gamePath = RouteName::Game->getPath(Slug::create($attempt->gameId, $attempt->gameName));
                            ?>
                            <tr>
                                <td class="text-nowrap small"><?= $renderTime($attempt->attemptedAt); ?></td>
                                <td>
                                    <a href="<?= Html::escape($gamePath); ?>" target="_blank" rel="noopener"><?=
                                        Html::escape($attempt->gameName);
                                    ?></a>
                                    <span class="badge text-bg-primary"><?= Html::escape($attempt->platform); ?></span>
                                    <a class="small" href="/admin/detail.php?game=<?= $attempt->gameId; ?>">details</a>
                                </td>
                                <td><span class="badge <?= $badgeClass; ?>"><?=
                                    Html::escape($resultLabel);
                                ?></span></td>
                                <td class="text-end"><?= $attempt->matchingGames; ?></td>
                                <td>
                                    <?php if ($attempt->linkedIgdbGameId === null) { ?>
                                        <span class="text-body-secondary">none</span>
                                    <?php } elseif (($attempt->linkedIgdbUrl ?? '') === '') { ?>
                                        <?= Html::escape($attempt->linkedIgdbName ?? 'not fetched yet'); ?>
                                        (IGDB ID <?= $attempt->linkedIgdbGameId; ?>)
                                    <?php } else { ?>
                                        <a href="<?= Html::escape((string) $attempt->linkedIgdbUrl); ?>" target="_blank"
                                            rel="noopener noreferrer"><?=
                                                Html::escape((string) $attempt->linkedIgdbName);
                                            ?></a>
                                        (IGDB ID <?= $attempt->linkedIgdbGameId; ?>)
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>

            <h2 class="h5">IGDB log, last two weeks</h2>
            <?php if ($logEntries === []) { ?>
                <p>No IGDB messages.</p>
            <?php } else { ?>
                <table class="table table-sm">
                    <tbody>
                        <?php foreach ($logEntries as $logEntry) { ?>
                            <tr>
                                <td class="text-nowrap small"><?= $renderTime($logEntry->time); ?></td>
                                <td><?= Html::escape($logEntry->message); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
                <a href="/admin/log.php">All logs</a>
            <?php } ?>
        </div>
    </body>
</html>
