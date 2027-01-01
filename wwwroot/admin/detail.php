<?php

declare(strict_types=1);

use PSN100\Admin\AdminBootstrap;
use PSN100\Admin\AdminRequest;
use PSN100\Admin\GameDetailPage;
use PSN100\BootstrapAssets;
use PSN100\CommaSeparatedValues;
use PSN100\GameAvailabilityStatus;
use PSN100\Html;
use PSN100\Platform;
use PSN100\RequestParameter;
use PSN100\RouteName;
use PSN100\Slug;

require_once __DIR__ . '/bootstrap.php';

$result = GameDetailPage::fromDatabase($database)->handle(AdminRequest::fromGlobals($_SERVER, $_POST), $_GET);
$game = $result->game;
$igdbLink = $result->igdbLink;

?>
<!doctype html>
<html lang="en" data-bs-theme="dark">
    <head>
        <!-- Required meta tags -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <link rel="icon" href="/img/favicon-admin.ico">
        <link href="<?= Html::escape(BootstrapAssets::stylesheetUrl()); ?>" rel="stylesheet">
        <title>Admin ~ Game Details</title>
    </head>
    <body>
        <div class="p-4">
            <a href="/admin/">Back</a><br><br>
            <?= $result->notice?->render(); ?>
            <form method="get" autocomplete="off">
                Game ID:<br>
                <input type="number" name="game"
                    value="<?= Html::escape(RequestParameter::toText($_GET['game'] ?? null)); ?>"><br>
                NP Communication ID:<br>
                <input type="text" name="np_communication_id" style="width: 300px;"
                    value="<?= Html::escape(RequestParameter::toText($_GET['np_communication_id'] ?? null)); ?>"><br>
                <small>Examples: NPWR10853_00, MERGE_048500</small><br>
                <input type="submit" value="Fetch">
            </form>

            <?php if ($game !== null) { ?>
                <?php
                $gameUrl = RouteName::Game->getPath(Slug::create($game->id, $game->name));
                $statuses = array_filter(GameAvailabilityStatus::cases(), $game->canHave(...));
                ?>
                <p>
                    Game page:
                    <a href="<?= Html::escape($gameUrl); ?>" target="_blank" rel="noopener">
                        <?= Html::escape($gameUrl); ?>
                    </a>
                    <?php if ($game->mergedGameId !== null) { ?>
                        <br>
                        Version of:
                        <a href="?game=<?= $game->mergedGameId; ?>">game <?= $game->mergedGameId; ?></a>
                    <?php } ?>
                </p>
                <form method="post" autocomplete="off">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                    <input type="hidden" name="task" value="save">
                    <input type="hidden" name="game" value="<?= $game->id; ?>"><br>
                    Name:<br>
                    <input type="text" name="name" style="width: 859px;" required
                        value="<?= Html::escape($game->name); ?>"><br>
                    Icon URL:<br>
                    <input type="text" name="icon_url" style="width: 859px;" maxlength="36"
                        value="<?= Html::escape($game->iconUrl); ?>"><br>
                    <?php $selectedPlatforms = CommaSeparatedValues::parseUppercaseTrimmed($game->platform); ?>
                    <fieldset class="mb-3">
                        <legend class="col-form-label pt-0">Platform:</legend>
                        <?php foreach (Platform::labelOrder() as $platform) { ?>
                            <?php $fieldId = 'platform-' . strtolower($platform); ?>
                            <div class="form-check form-check-inline">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    id="<?= Html::escape($fieldId); ?>"
                                    name="platform[]"
                                    value="<?= Html::escape($platform); ?>"
                                    <?= in_array($platform, $selectedPlatforms, true) ? 'checked' : ''; ?>
                                >
                                <label class="form-check-label" for="<?= Html::escape($fieldId); ?>">
                                    <?= Html::escape($platform); ?>
                                </label>
                            </div>
                        <?php } ?>
                    </fieldset>
                    Set Version:<br>
                    <input type="text" name="set_version" style="width: 859px;"
                        value="<?= Html::escape($game->setVersion); ?>"><br>
                    Region:<br>
                    <input type="text" name="region" style="width: 859px;" maxlength="2"
                        value="<?= Html::escape($game->region); ?>"><br>
                    NP Communication ID:<br>
                    <input type="text" style="width: 859px;"
                        value="<?= Html::escape($game->npCommunicationId); ?>" readonly><br>
                    PSNProfiles ID:<br>
                    <input type="text" name="psnprofiles_id" style="width: 859px;" inputmode="numeric"
                        value="<?= Html::escape($game->psnprofilesId); ?>"><br>
                    Obsolete Game IDs:<br>
                    <input type="text" name="obsolete_ids" style="width: 859px;" maxlength="255"
                        value="<?= Html::escape($game->obsoleteIds); ?>"><br>
                    <small>Comma separated IDs of the games that replace this one.</small><br>
                    Message:<br>
                    <textarea name="message" rows="6"
                        cols="120"><?= Html::escape($game->message); ?></textarea><br><br>
                    <label for="status">Status:</label><br>
                    <select id="status" name="status" class="form-select" style="max-width: 300px;">
                        <?php foreach ($statuses as $status) { ?>
                            <option value="<?= $status->value; ?>" <?= $status === $game->status ? 'selected' : ''; ?>>
                                <?= Html::escape($status->label()); ?>
                            </option>
                        <?php } ?>
                    </select><br><br>
                    <input type="submit" value="Submit">
                </form>

                <h2 class="h5 mt-4">IGDB</h2>
                <form method="post" autocomplete="off">
                    <?php AdminBootstrap::renderCsrfField(); ?>
                    <input type="hidden" name="task" value="link">
                    <input type="hidden" name="game" value="<?= $game->id; ?>">
                    <label for="igdb_id">IGDB ID:</label><br>
                    <input type="text" id="igdb_id" name="igdb_id" inputmode="numeric" style="width: 200px;"
                        value="<?= $igdbLink?->igdbGameId; ?>">
                    <input type="submit" value="Save IGDB ID"><br>
                    <small>The number shown as "IGDB ID" on the game's page at igdb.com. Leave empty to remove the
                        link. A removed or replaced IGDB ID is remembered as rejected for this game.</small>
                </form>
                <?php if ($igdbLink !== null) { ?>
                    <p class="mt-2">
                        Linked by <?= Html::escape($igdbLink->source->label()); ?>
                        on <?= Html::escape($igdbLink->linkedAt->format('Y-m-d H:i')); ?>.
                        <?php if ($igdbLink->missingOnIgdb) { ?>
                            <strong class="text-danger">IGDB has no game with this ID.</strong>
                        <?php } elseif ($igdbLink->isFetched()) { ?>
                            IGDB name:
                            <?php if (($igdbLink->igdbGameUrl ?? '') !== '') { ?>
                                <a href="<?= Html::escape((string) $igdbLink->igdbGameUrl); ?>" target="_blank"
                                    rel="noopener noreferrer"><?= Html::escape((string) $igdbLink->igdbGameName); ?></a>
                            <?php } else { ?>
                                <?= Html::escape((string) $igdbLink->igdbGameName); ?>
                            <?php } ?>
                        <?php } else { ?>
                            Waiting for the next IGDB sync.
                        <?php } ?>
                    </p>
                <?php } ?>
            <?php } ?>
        </div>
    </body>
</html>
