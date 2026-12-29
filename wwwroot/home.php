<?php

declare(strict_types=1);

use PSN100\GameCardPicture;
use PSN100\HomepageContentService;
use PSN100\HomepagePopularGamesFilter;
use PSN100\Html;
use PSN100\PsnOnlineIdValidator;
use PSN100\StaticAsset;

$popularGamesFilter = HomepagePopularGamesFilter::fromArray($_GET ?? []);
$contentService = new HomepageContentService($database);
$newGames = $contentService->getNewGames();
$newDlcs = $contentService->getNewDlcs();
$popularGames = $contentService->getPopularGames($popularGamesFilter);

$title = 'PSN 100% ~ PlayStation Leaderboards & Trophies';
require_once("header.php");
?>

<main class="container">
    <div class="bg-body-tertiary p-3 rounded mb-3">
        <div class="row row-cols">
            <div class="col">
                <div class="input-group mb-1">
                    <input type="text" class="form-control" placeholder="PSN name..." id="player" minlength="3"
                        maxlength="16" pattern="<?= Html::escape(PsnOnlineIdValidator::HTML_PATTERN); ?>"
                        aria-label="PSN name..." aria-describedby="player-button">
                    <button class="btn btn-primary" type="button" id="player-button">Update</button>
                </div>
            </div>
        </div>
        
        <div class="row justify-content-center" id="queue-result" style="display: none;">
            <div class="col text-center">
                <span id="add-to-queue-result"></span>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 col-lg-8">
            <!-- New Games -->
            <div class="row mb-3">
                <div class="col">
                    <div class="bg-body-tertiary p-3 rounded">
                        <h1>New Games</h1>
                        <div class="row">
                            <?php
                            foreach ($newGames as $item) {
                                $game = $item->game;
                                ?>
                                <div class="col-12 col-md-6 col-lg-4 col-xl-3 text-center mb-2">
                                    <div class="vstack gap-1">
                                        <?= GameCardPicture::render(
                                            $game,
                                            $game->getPath(),
                                            $game->getIconPath(),
                                            $game->name
                                        ); ?>
                                        <div><?= $item->trophies->render(); ?></div>
                                        <div class="text-center">
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($game->getPath()); ?>"><?=
                                                    Html::escape($game->name);
                                                ?></a>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- New DLCs -->
            <div class="row mb-3">
                <div class="col">
                    <div class="bg-body-tertiary p-3 rounded">
                        <h1>New DLCs</h1>
                        <div class="row">
                            <?php
                            foreach ($newDlcs as $dlc) {
                                ?>
                                <div class="col-12 col-md-6 col-lg-4 col-xl-3 text-center mb-2">
                                    <div class="vstack gap-1">
                                        <?= GameCardPicture::render(
                                            $dlc->game,
                                            $dlc->getPath(),
                                            $dlc->getIconPath(),
                                            $dlc->name
                                        ); ?>
                                        <div><?= $dlc->trophies->render(withPlatinum: false); ?></div>
                                        <div class="text-center">
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($dlc->getPath()); ?>">
                                                <small><?= Html::escape($dlc->game->name); ?></small><br><?=
                                                    Html::escape($dlc->name);
                                                ?>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                <?php
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Popular Games -->
        <div class="col-12 col-lg-4" id="popular-games" style="scroll-margin-top: 0.5rem;">
            <div class="bg-body-tertiary p-3 rounded">
                <h1>Popular Games</h1>
                <form method="get" class="mb-3" id="popular-games-filter">
                    <div class="row">
                        <div class="col-8">
                            <div class="form-floating">
                                <select class="form-select form-select-sm" name="platform" id="popular-platform">
                                    <?php
                                    $platformOptions = HomepagePopularGamesFilter::getPlatformOptions();
                                    foreach ($platformOptions as $platformValue => $platformLabel) {
                                        ?>
                                        <option value="<?= Html::escape($platformValue); ?>"<?=
                                            (
                                                $popularGamesFilter->isPlatformSelected($platformValue) ? ' selected'
                                                    : ''
                                                       );
                                                        ?>>
                                            <?= Html::escape($platformLabel); ?>
                                        </option>
                                        <?php
                                    }
                                    ?>
                                </select>
                                <label for="popular-platform" class="form-label mb-1">Platform</label>
                            </div>
                        </div>
                        <div class="col-4 d-flex align-items-center">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" name="exclusive"
                                    value="true"
                                    id="popular-exclusive"<?=
                                        ($popularGamesFilter->isExclusiveOnly() ? ' checked' : '');
                                    ?>>
                                <label class="form-check-label" for="popular-exclusive">Exclusive</label>
                            </div>
                        </div>
                    </div>
                </form>
                <?php
                foreach ($popularGames as $popularGame) {
                    $game = $popularGame->game;
                    $gamePath = Html::escape($game->getPath());
                    ?>
                    <div class="row mb-3">
                        <!-- image -->
                        <div class="col-4">
                            <div class="card">
                                <div class="d-flex justify-content-center align-items-center" style="height: 7rem;">
                                    <a href="<?= $gamePath; ?>">
                                        <img class="card-img object-fit-cover" style="height: 7rem;"
                                            src="<?= Html::escape($game->getIconPath()); ?>"
                                            alt="<?= Html::escape($game->name); ?>">
                                    </a>
                                </div>
                            </div>
                        </div>

                        <!-- name, platforms and status -->
                        <div class="col-5 d-flex align-items-center">
                            <div>
                                <div class="row">
                                    <div class="col">
                                        <a class="link-underline link-underline-opacity-0
                                            link-underline-opacity-100-hover" href="<?= $gamePath; ?>">
                                            <?= Html::escape($game->name); ?>
                                        </a>
                                    </div>
                                </div>
                                <div class="row">
                                    <div class="col"><?= $game->renderPlatforms('mt-2'); ?></div>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Players -->
                        <div class="col-3 text-end d-flex align-items-center">
                            <div class="ms-auto">
                                <span class="fw-bold"><?= number_format($popularGame->recentPlayers); ?></span>
                                <br>Players
                            </div>
                        </div>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
    </div>
</main>

<script src="<?= Html::escape(StaticAsset::url('/js/player-queue-manager.js')); ?>" defer></script>

<?php
require_once("footer.php");
?>
