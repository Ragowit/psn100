<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\GameHeaderService;
use PSN100\GameService;
use PSN100\Html;
use PSN100\Igdb\IgdbGameInfoService;
use PSN100\Igdb\IgdbLinkRepository;
use PSN100\Igdb\IgdbRejectionRepository;
use PSN100\Igdb\IgdbSubmissionRepository;
use PSN100\Igdb\IgdbSubmissionRequest;
use PSN100\Igdb\IgdbSubmissionService;
use PSN100\IpRateLimitService;
use PSN100\RouteName;

if (!isset($gameId)) {
    header('Location: /game/', true, 303);
    die();
}

$gameService = new GameService($database);
$game = $gameService->getGame((int) $gameId);
if ($game === null) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

$gameHeaderService = new GameHeaderService($database, igdbGameInfoService: new IgdbGameInfoService($database));
$gameHeaderData = $gameHeaderService->buildHeaderData($game);
$gameSlug = $game->getSlug();

$igdbSubmissionService = new IgdbSubmissionService(
    new IgdbLinkRepository($database),
    new IgdbRejectionRepository($database),
    new IgdbSubmissionRepository($database),
    new IpRateLimitService($database),
);
$igdbTarget = $igdbSubmissionService->resolveTarget(
    $game->getNpCommunicationId(),
    $game->getParentNpCommunicationId()
);
$igdbRequest = IgdbSubmissionRequest::fromArrays($_POST ?? [], $_SERVER ?? []);
$igdbResult = $igdbSubmissionService->handle($igdbTarget, $igdbRequest);
$igdbLink = $igdbTarget->link;
$igdbInputValue = ($igdbResult !== null && !$igdbResult->success) ? $igdbRequest->reference : '';

$igdbSubmissionPage = true;
$title = $game->getName() . ' IGDB ~ PSN 100%';
require_once 'header.php';
?>
<main class="container">
    <?php require_once 'game_header.php'; ?>

    <div class="p-3">
        <div class="row">
            <div class="col-12 text-center">
                <a class="btn btn-outline-primary" href="<?=
                    Html::escape(RouteName::Game->getPath($gameSlug));
                ?>">Back to the game</a>
            </div>
        </div>
    </div>

    <?php
    if ($igdbResult !== null) {
        ?>
        <div class="alert alert-<?= $igdbResult->success ? 'success' : 'warning'; ?>" role="alert">
            <?= Html::escape($igdbResult->message); ?>
        </div>
        <?php
    }
    ?>

    <div class="bg-body-tertiary p-3 rounded mb-3">
        <form method="post" autocomplete="off">
            <?= CsrfTokenManager::hiddenField('public'); ?>
            <?php
            if ($igdbLink === null) {
                ?>
                <h2 class="h4">Suggest the IGDB game</h2>
                <p>
                    Find this game on <a href="https://www.igdb.com/" target="_blank"
                        rel="noopener noreferrer">igdb.com</a> and paste the link to its page, or its IGDB ID.
                    An admin reviews every suggestion before the game information shows up here.
                </p>
                <div class="mb-3">
                    <label for="igdb_reference" class="form-label">IGDB link or ID</label>
                    <input type="text" class="form-control" id="igdb_reference" name="igdb_reference"
                        maxlength="255" required placeholder="https://www.igdb.com/games/..."
                        value="<?= Html::escape($igdbInputValue); ?>">
                </div>
                <button type="submit" class="btn btn-primary">Send suggestion</button>
                <?php
            } else {
                $linkedName = $igdbLink->igdbGameName === null
                    ? 'IGDB ID ' . $igdbLink->igdbGameId
                    : $igdbLink->igdbGameName . ' (IGDB ID ' . $igdbLink->igdbGameId . ')';
                ?>
                <h2 class="h4">Wrong IGDB game?</h2>
                <p>
                    This trophy list is linked to
                    <?php
                    if (($igdbLink->igdbGameUrl ?? '') !== '') {
                        ?>
                        <a href="<?= Html::escape((string) $igdbLink->igdbGameUrl); ?>" target="_blank"
                            rel="noopener noreferrer"><?= Html::escape($linkedName); ?></a>
                        <?php
                    } else {
                        echo Html::escape($linkedName);
                    }
                    ?>.
                    <?php
                    if ($igdbTarget->npCommunicationId !== $game->getNpCommunicationId()) {
                        ?>
                        The link belongs to the merged game this list is part of.
                        <?php
                    }
                    ?>
                    If that's the wrong game, tell us which one is right, or leave the field empty if no IGDB game
                    fits.
                </p>
                <p class="text-body-secondary">
                    Wrong genres, dates or companies are corrected on IGDB itself. We pick up changes there
                    automatically.
                </p>
                <div class="mb-3">
                    <label for="igdb_reference" class="form-label">Correct IGDB link or ID (optional)</label>
                    <input type="text" class="form-control" id="igdb_reference" name="igdb_reference"
                        maxlength="255" placeholder="https://www.igdb.com/games/..."
                        value="<?= Html::escape($igdbInputValue); ?>">
                </div>
                <button type="submit" class="btn btn-primary">Report wrong game</button>
                <?php
            }
            ?>
        </form>
    </div>
</main>

<?php
require_once 'footer.php';
