<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\IgdbSubmissionAdminAction;
use PSN100\Admin\IgdbSubmissionAdminPage;
use PSN100\BootstrapAssets;
use PSN100\Html;
use PSN100\HttpMethod;
use PSN100\Igdb\IgdbLinkManager;
use PSN100\Igdb\IgdbLookupStatus;
use PSN100\Igdb\IgdbSubmissionQueue;
use PSN100\Igdb\IgdbSubmissionQueueEntry;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\RouteName;
use PSN100\Slug;

require_once __DIR__ . '/bootstrap.php';

$igdbSubmissions = new IgdbSubmissionRepository($database);
$igdbAdminPage = new IgdbSubmissionAdminPage(IgdbLinkManager::create($database), $igdbSubmissions);

$successMessage = null;
$errorMessage = null;
if (HttpMethod::fromServer($_SERVER)->isPost()) {
    ['success' => $successMessage, 'error' => $errorMessage] = $igdbAdminPage->handlePost($_POST ?? []);
}

$queueEntries = new IgdbSubmissionQueue($database)->findOpen();
$notFound = IgdbLookupStatus::NotFound;

/**
 * Renders one action button as its own small form.
 */
$renderAction = static function (
    IgdbSubmissionQueueEntry $entry,
    IgdbSubmissionAdminAction $action,
    string $label,
    string $buttonClass,
    ?int $igdbGameId = null
): void {
    ?>
    <form method="post" class="d-inline">
        <?php AdminBootstrap::renderCsrfField(); ?>
        <input type="hidden" name="action" value="<?= Html::escape($action->value); ?>">
        <input type="hidden" name="np_communication_id" value="<?= Html::escape($entry->npCommunicationId); ?>">
        <?php if ($igdbGameId !== null) { ?>
            <input type="hidden" name="igdb_game_id" value="<?= $igdbGameId; ?>">
        <?php } ?>
        <button type="submit" class="btn btn-sm <?= Html::escape($buttonClass); ?>"><?=
            Html::escape($label);
        ?></button>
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
        <title>Admin ~ IGDB Suggestions</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <h1 class="h4">IGDB Suggestions</h1>
            <p class="text-body-secondary">
                Visitors' suggestions for games without an IGDB link, and reports of wrong links. Names and platforms
                are looked up on IGDB by the IGDB cron job, so a new suggestion can show "looking up" for up to ten
                minutes. Accepting or rejecting remembers replaced and rejected IGDB IDs for the game.
            </p>

            <?php if ($successMessage !== null) { ?>
                <div class="alert alert-success" role="alert"><?= Html::escape($successMessage); ?></div>
            <?php } ?>
            <?php if ($errorMessage !== null) { ?>
                <div class="alert alert-warning" role="alert"><?= Html::escape($errorMessage); ?></div>
            <?php } ?>

            <?php if ($queueEntries === []) { ?>
                <p>No open suggestions or reports.</p>
            <?php } ?>

            <?php foreach ($queueEntries as $entry) { ?>
                <?php $gamePath = RouteName::Game->getPath(Slug::create($entry->gameId, $entry->gameName)); ?>
                <div class="card mb-3">
                    <div class="card-header">
                        <a href="<?= Html::escape($gamePath); ?>" target="_blank" rel="noopener">
                            <?= Html::escape($entry->gameName); ?></a>
                        <span class="badge text-bg-primary"><?= Html::escape($entry->platform); ?></span>
                        <small class="text-body-secondary">
                            <?= Html::escape($entry->npCommunicationId); ?> &bull; first sent
                            <?= Html::escape($entry->firstSubmittedAt); ?> &bull;
                            <a href="/admin/detail.php?game=<?= $entry->gameId; ?>">Game Details</a>
                        </small>
                    </div>
                    <div class="card-body">
                        <p class="mb-2">
                            Current link:
                            <?php if ($entry->linkedIgdbGameId === null) { ?>
                                none
                            <?php } elseif (($entry->linkedIgdbUrl ?? '') === '') { ?>
                                <?= Html::escape($entry->linkedIgdbName ?? 'not fetched yet'); ?>
                                (IGDB ID <?= $entry->linkedIgdbGameId; ?>)
                            <?php } else { ?>
                                <a href="<?= Html::escape((string) $entry->linkedIgdbUrl); ?>" target="_blank"
                                    rel="noopener noreferrer"><?=
                                        Html::escape((string) $entry->linkedIgdbName);
                                    ?></a>
                                (IGDB ID <?= $entry->linkedIgdbGameId; ?>)
                            <?php } ?>
                        </p>

                        <?php if ($entry->noMatchReports > 0) { ?>
                            <p class="mb-2">
                                <strong><?= $entry->noMatchReports; ?></strong>
                                <?= $entry->noMatchReports === 1 ? 'visitor says' : 'visitors say'; ?>
                                the link is wrong without naming another game.
                            </p>
                        <?php } ?>

                        <?php if ($entry->proposals !== []) { ?>
                            <table class="table table-sm align-middle mb-2">
                                <thead>
                                    <tr>
                                        <th>Proposed IGDB game</th>
                                        <th>IGDB platforms</th>
                                        <th class="text-center">Votes</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($entry->proposals as $proposal) { ?>
                                        <tr>
                                            <td>
                                                <?php if ($proposal->lookupStatus === IgdbLookupStatus::Found) { ?>
                                                    <a href="<?= Html::escape($proposal->igdbUrl); ?>"
                                                        target="_blank" rel="noopener noreferrer"><?=
                                                            Html::escape((string) $proposal->igdbName);
                                                        ?></a>
                                                    (IGDB ID <?= (int) $proposal->igdbGameId; ?>)
                                                    <?php if ($proposal->rejectedBefore) { ?>
                                                        <span class="badge text-bg-warning">rejected before</span>
                                                    <?php } ?>
                                                <?php } elseif ($proposal->lookupStatus === $notFound) { ?>
                                                    <?= Html::escape($proposal->reference); ?>
                                                    <span class="badge text-bg-danger">not found on IGDB</span>
                                                <?php } else { ?>
                                                    <?= Html::escape($proposal->reference); ?>
                                                    <span class="badge text-bg-secondary">looking up</span>
                                                <?php } ?>
                                            </td>
                                            <td><?= Html::escape($proposal->igdbPlatforms); ?></td>
                                            <td class="text-center"><?= $proposal->count; ?></td>
                                            <td class="text-end">
                                                <?php
                                                if (
                                                    $proposal->lookupStatus === IgdbLookupStatus::Found
                                                    && $proposal->igdbGameId !== null
                                                ) {
                                                    $renderAction(
                                                        $entry,
                                                        IgdbSubmissionAdminAction::Accept,
                                                        'Accept',
                                                        'btn-success',
                                                        $proposal->igdbGameId
                                                    );
                                                    $renderAction(
                                                        $entry,
                                                        IgdbSubmissionAdminAction::Reject,
                                                        'Reject',
                                                        'btn-outline-danger',
                                                        $proposal->igdbGameId
                                                    );
                                                } elseif ($proposal->lookupStatus === IgdbLookupStatus::NotFound) {
                                                    $renderAction(
                                                        $entry,
                                                        IgdbSubmissionAdminAction::DiscardNotFound,
                                                        'Discard',
                                                        'btn-outline-secondary'
                                                    );
                                                }
                                                ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>

                        <?php
                        if ($entry->linkedIgdbGameId !== null) {
                            $renderAction(
                                $entry,
                                IgdbSubmissionAdminAction::Unlink,
                                'Remove current link',
                                'btn-outline-danger'
                            );
                        }

                        $renderAction(
                            $entry,
                            IgdbSubmissionAdminAction::Dismiss,
                            $entry->linkedIgdbGameId === null ? 'Dismiss all' : 'Keep link, dismiss all',
                            'btn-outline-secondary'
                        );
                        ?>
                    </div>
                </div>
            <?php } ?>
        </div>
    </body>
</html>
