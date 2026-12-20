<?php

declare(strict_types=1);

use PSN100\CommaSeparatedValues;
use PSN100\Game\GameDetails;
use PSN100\Game\GameHeaderData;
use PSN100\Game\GamePlayerProgress;
use PSN100\GameAvailabilityStatus;
use PSN100\GameMessageSanitizer;
use PSN100\Html;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\Platform;

/** @var GameDetails $game */
/** @var GameHeaderData $gameHeaderData */
/** @var GamePlayerProgress|null $gamePlayer */

$encodedPlayer = isset($player) ? rawurlencode((string) $player) : null;
$escapedPlayer = isset($player) ? Html::escape((string) $player) : null;
?>
<div class="row">
    <?php
    if ($gameHeaderData->hasMergedParent()) {
        $parentGame = $gameHeaderData->getParentGame();
        if ($parentGame !== null) {
            $parentLink = $parentGame->getId() . '-' . $utility->slugify($parentGame->getName());
            if ($encodedPlayer !== null) {
                $parentLink .= '/' . $encodedPlayer;
            }
            ?>
            <div class="col-12">
                <div class="alert alert-warning" role="alert">
                    This game has been merged into
                        <a href="/game/<?= $parentLink; ?>"><?= Html::escape($parentGame->getName()); ?></a>. Earned
                        trophies in this entry will not be accounted for on any leaderboard.
                </div>
            </div>
            <?php
        }
    }

    if ($gameHeaderData->hasUnobtainableTrophies()) {
        $unobtainableTrophies = $gameHeaderData->getUnobtainableTrophyCount();
        ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                This game has <?= $unobtainableTrophies; ?> unobtainable
                    <?= ($unobtainableTrophies === 1) ? 'trophy' : 'trophies'; ?>.
            </div>
        </div>
        <?php
    }

    if ($gameHeaderData->hasPsnpPlusNote()) {
        ?>
        <div class="col-12">
            <div class="alert alert-info" role="alert">
                <strong>PSNP+ note:</strong> <?= $gameHeaderData->getPsnpPlusNote(); ?>
            </div>
        </div>
        <?php
    }

    $status = $game->getStatus();

    $replacementText = null;
    if ($gameHeaderData->hasObsoleteReplacements()) {
        $replacementLinks = [];
        foreach ($gameHeaderData->getObsoleteReplacements() as $replacement) {
            $replacementLink = '/game/' . $replacement->getId() . '-' . $utility->slugify($replacement->getName());
            if ($encodedPlayer !== null) {
                $replacementLink .= '/' . $encodedPlayer;
            }

            $replacementLinks[] = sprintf(
                '<a href="%s">%s</a>',
                Html::escape($replacementLink),
                Html::escape($replacement->getName())
            );
        }

        if (count($replacementLinks) === 2) {
            $replacementText = implode(' and ', $replacementLinks);
        } elseif (count($replacementLinks) > 2) {
            $lastLink = array_last($replacementLinks);
            $replacementText = implode(', ', array_slice($replacementLinks, 0, -1)) . ', and ' . $lastLink;
        } else {
            $replacementText = array_first($replacementLinks);
        }
    }

    if ($status === GameAvailabilityStatus::DELISTED_AND_OBSOLETE) {
        ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                This game is delisted &amp; obsolete, no trophies will be accounted for on any leaderboard.
                <?php
                if ($replacementText !== null) {
                    ?>
                    Please play <?= $replacementText; ?> instead.
                    <?php
                }
                ?>
            </div>
        </div>
        <?php
    } elseif ($status === GameAvailabilityStatus::DELISTED) {
        ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                This game is delisted, no trophies will be accounted for on any leaderboard.
            </div>
        </div>
        <?php
    } elseif ($gameHeaderData->hasObsoleteReplacements()) {
        ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                This game is obsolete, no trophies will be accounted for on any leaderboard. Please play
                    <?= $replacementText; ?> instead.
            </div>
        </div>
        <?php
    }

    if ($game->hasMessage()) {
        ?>
        <div class="col-12">
            <div class="alert alert-warning" role="alert">
                <?= GameMessageSanitizer::sanitize($game->getMessage()); ?>
            </div>
        </div>
        <?php
    }
    ?>
</div>

<div class="bg-body-tertiary p-3 rounded mb-3">
    <div class="row">
        <div class="col-12 col-lg-2">
            <?php
            $gameIconUrl = $game->getIconUrl();
            $gamePlatform = $game->getPlatform();
            $iconPath = ($gameIconUrl === '.png')
                ? (Platform::usesPlayStation5Assets($gamePlatform)
                    ? '../missing-ps5-game-and-trophy.png'
                    : '../missing-ps4-game.png')
                : $gameIconUrl;
            ?>
            <img class="card-img object-fit-scale" style="height: 11.5rem;"
                src="/img/title/<?= Html::escape($iconPath); ?>" alt="<?= Html::escape($game->getName()); ?>">
        </div>

        <div class="col-12 col-lg-6">
            <div class="vstack gap-3">
                <div class="hstack">
                    <div>
                        <h1><?= Html::escape($game->getName()); ?></h1>
                    </div>

                    <?php
                    if ($gameHeaderData->hasStacks() || $gameHeaderData->hasReplacedTitles()) {
                        ?>
                        <div class="hstack gap-2 ms-auto align-self-start">
                        <?php
                        if ($gameHeaderData->hasStacks()) {
                            $stacks = $gameHeaderData->getStacks();
                            ?>
                            <!-- Stacks -->
                            <div class="dropdown">
                            <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                                aria-expanded="false">
                                Stacks (<?= count($stacks); ?>)
                            </button>
                            <ul class="dropdown-menu">
                                <?php
                                foreach ($stacks as $stack) {
                                    $stackLink = $stack->getId() . '-' . $utility->slugify($stack->getName());
                                    if ($encodedPlayer !== null) {
                                        $stackLink .= '/' . $encodedPlayer;
                                    }

                                    $region = $stack->getRegion();
                                    ?>
                                    <li class="dropdown-item">
                                        <a class="dropdown-item" href="/game/<?= $stackLink; ?>">
                                            <?= Html::escape($stack->getName()); ?>
                                            <span class="badge rounded-pill
                                                text-bg-primary"><?= Html::escape($stack->getPlatform()); ?></span>
                                            <?php
                                            if ($region !== null) {
                                                ?>
                                                <span class="badge rounded-pill
                                                    text-bg-primary"><?= Html::escape($region); ?></span>
                                                <?php
                                            }
                                            ?>
                                        </a>
                                    </li>
                                    <?php
                                }
                                ?>
                            </ul>
                            </div>
                            <?php
                        }

                        if ($gameHeaderData->hasReplacedTitles()) {
                            $replacedTitles = $gameHeaderData->getReplacedTitles();
                            ?>
                            <!-- Replaced games -->
                            <div class="dropdown">
                                <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                                    aria-expanded="false">
                                    Replaces (<?= count($replacedTitles); ?>)
                                </button>
                                <ul class="dropdown-menu">
                                    <?php
                                    foreach ($replacedTitles as $replacedTitle) {
                                        $replacedTitleLink = $replacedTitle->getId() . '-' . $utility->slugify(
                                            $replacedTitle->getName()
                                        );
                                        if ($encodedPlayer !== null) {
                                            $replacedTitleLink .= '/' . $encodedPlayer;
                                        }

                                        $region = $replacedTitle->getRegion();
                                        ?>
                                        <li>
                                            <a class="dropdown-item" href="/game/<?= $replacedTitleLink; ?>">
                                                <?= Html::escape($replacedTitle->getName()); ?>
                                                <span class="badge rounded-pill
                                                    text-bg-primary"><?=
                                                        Html::escape($replacedTitle->getPlatform());
                                                    ?></span>
                                                <?php
                                                if ($region !== null) {
                                                    ?>
                                                    <span class="badge rounded-pill
                                                        text-bg-primary"><?= Html::escape($region); ?></span>
                                                    <?php
                                                }
                                                ?>
                                            </a>
                                        </li>
                                        <?php
                                    }
                                    ?>
                                </ul>
                            </div>
                            <?php
                        }
                        ?>
                        </div>
                        <?php
                    }
                    ?>
                </div>

                <div>
                    <?php
                    foreach (CommaSeparatedValues::parseTrimmed($gamePlatform) as $platform) {
                        echo '<span class="badge rounded-pill text-bg-primary p-2 me-1">' . Html::escape($platform)
                            . '</span> ';
                    }
                    ?>
                </div>

                <div>
                    <?php
                    $region = $game->getRegion();
                    ?>
                    Version: <?= Html::escape($game->getSetVersion()); ?>
                    <?= (
                        $region === null ? '' : " <span class=\"badge rounded-pill text-bg-primary\">"
                            . Html::escape($region) . '</span>'
                    ) ?>
                </div>

                <div>
                    <?php
                    if ($escapedPlayer !== null && $encodedPlayer !== null) {
                        ?>
                        <small>Viewing as <a class="link-underline link-underline-opacity-0
                            link-underline-opacity-100-hover"
                            href="/player/<?= $encodedPlayer; ?>"><?= $escapedPlayer; ?></a></small>
                        <?php
                    }
                    ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="vstack gap-3 bg-dark-subtle rounded p-3 h-100">
                <div class="text-center">
                    <?php
                    if (isset($gamePlayer) && $gamePlayer instanceof GamePlayerProgress) {
                        ?>
                        <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                            <span class="trophy-platinum"><?= $gamePlayer->getPlatinumCount(); ?>/<?=
                                $game->getPlatinum();
                            ?></span>
                            &bull; <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                            <span class="trophy-gold"><?= $gamePlayer->getGoldCount(); ?>/<?=
                                $game->getGold();
                            ?></span>
                            &bull; <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                            <span class="trophy-silver"><?= $gamePlayer->getSilverCount(); ?>/<?=
                                $game->getSilver();
                            ?></span>
                            &bull; <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                            <span class="trophy-bronze"><?= $gamePlayer->getBronzeCount(); ?>/<?=
                                $game->getBronze();
                            ?></span>
                        <?php
                    } else {
                        ?>
                        <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                            <span class="trophy-platinum"><?= $game->getPlatinum(); ?></span> &bull;
                            <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                            <span class="trophy-gold"><?= $game->getGold(); ?></span> &bull;
                            <img src="/img/trophy-silver.svg" alt="Silver" height="18">
                            <span class="trophy-silver"><?= $game->getSilver(); ?></span> &bull;
                            <img src="/img/trophy-bronze.svg" alt="Bronze" height="18">
                            <span class="trophy-bronze"><?= $game->getBronze(); ?></span>
                        <?php
                    }
                    ?>
                </div>

                <?php
                if (isset($gamePlayer) && $gamePlayer instanceof GamePlayerProgress) {
                    ?>
                    <div>
                        <div class="progress" role="progressbar" aria-label="Player trophy progress"
                            aria-valuenow="<?= $gamePlayer->getProgress(); ?>" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar"
                                style="width: <?= $gamePlayer->getProgress(); ?>%"><?=
                                    $gamePlayer->getProgress();
                                ?>%</div>
                        </div>

                        <?php
                        if (
                            isset($gamePlayer)
                            && $gamePlayer instanceof GamePlayerProgress
                            && $gamePlayer->isCompleted()
                        ) {
                            ?>
                            <div class="text-center mt-2">
                                <span class='badge rounded-pill text-bg-success'
                                    title='Player has completed this game to 100%!'>Completed!</span>
                            </div>
                            <?php
                        }
                        ?>
                    </div>
                    <?php
                }
                ?>

                <div class="text-center">
                    <?= number_format($game->getOwnersCompleted()); ?> of
                        <?= number_format($game->getOwners()); ?> players (<?= $game->getDifficulty(); ?>%) have 100%
                        this game.
                </div>

                <div class="text-center">
                    <?php
                    $details = [];

                    if ($game->shouldShowRarityPoints()) {
                        $details[] = number_format($game->getRarityPoints()) . ' Rarity Points';
                        $details[] = number_format($game->getInGameRarityPoints()) . ' Difficulty Points';
                    } else {
                        $statusBadge = $game->getStatusBadge();
                        if ($statusBadge !== null) {
                            $details[] = sprintf(
                                "<span class='%s' title='%s'>%s</span>",
                                $statusBadge->getCssClass(),
                                $statusBadge->getTooltip(),
                                $statusBadge->getLabel()
                            );
                        }
                    }

                    echo implode('<br>', $details);
                    ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$igdbGameInfo = $gameHeaderData->getIgdbGameInfo();
$igdbPageSlug = $game->getId() . '-' . $utility->slugify($game->getName());
if ($igdbGameInfo !== null) {
    // Each row is [label, value as HTML]. Values are escaped here.
    $igdbRows = [];

    $releaseParts = [];
    $igdbFirstRelease = $igdbGameInfo->firstReleaseDate;
    if ($igdbFirstRelease !== null) {
        $releaseParts[] = '<time datetime="' . $igdbFirstRelease->format('Y-m-d') . '">'
            . $igdbFirstRelease->format('Y-m-d') . '</time>';
    }

    $platformReleaseTexts = [];
    foreach ($igdbGameInfo->platformReleaseDates as $platformReleaseDate) {
        $platformReleaseTexts[] = Html::escape($platformReleaseDate->platform) . ': <time datetime="'
            . $platformReleaseDate->date->format('Y-m-d') . '">'
            . $platformReleaseDate->date->format('Y-m-d') . '</time>';
    }

    if ($platformReleaseTexts !== []) {
        $releaseParts[] = $igdbFirstRelease === null
            ? implode(', ', $platformReleaseTexts)
            : '(' . implode(', ', $platformReleaseTexts) . ')';
    }

    if ($releaseParts !== []) {
        $igdbRows[] = ['Release date', implode(' ', $releaseParts)];
    }

    foreach ($igdbGameInfo->groups as $igdbGroup) {
        // Each value lists the games that share it; [exact] lists games with exactly this set.
        $igdbLinks = [];
        foreach ($igdbGroup->entries as $igdbEntry) {
            $igdbQuery = http_build_query(IgdbGameListFilter::queryFor($igdbGroup->relation, [$igdbEntry->id]));
            $igdbLinks[] = '<a href="/game?' . Html::escape($igdbQuery) . '">'
                . Html::escape($igdbEntry->name) . '</a>';
        }
        $igdbExactQuery = http_build_query(
            IgdbGameListFilter::queryFor($igdbGroup->relation, $igdbGroup->ids(), true)
        );
        $igdbRows[] = [
            Html::escape($igdbGroup->label),
            implode(', ', $igdbLinks) . ' <a class="link-secondary small" href="/game?' . Html::escape($igdbExactQuery)
                . '" title="Games with exactly these ' . Html::escape(strtolower($igdbGroup->label)) . '">[exact]</a>',
        ];
    }

    $igdbColumns = $igdbRows === [] ? [] : array_chunk($igdbRows, (int) ceil(count($igdbRows) / 2));
    ?>
    <div class="bg-body-tertiary p-3 rounded mb-3">
        <div class="row">
            <?php
            foreach ($igdbColumns as $igdbColumn) {
                ?>
                <div class="col-12 col-lg-6">
                    <dl class="row mb-0">
                        <?php
                        foreach ($igdbColumn as [$igdbLabel, $igdbValue]) {
                            ?>
                            <dt class="col-sm-4"><?= $igdbLabel; ?></dt>
                            <dd class="col-sm-8"><?= $igdbValue; ?></dd>
                            <?php
                        }
                        ?>
                    </dl>
                </div>
                <?php
            }
            ?>
        </div>
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <small>
                <?php
                if ($igdbGameInfo->playStationStoreUrl !== null) {
                    ?>
                    <a href="<?= Html::escape($igdbGameInfo->playStationStoreUrl); ?>" target="_blank"
                        rel="noopener noreferrer">PlayStation Store</a>
                    <?php
                }
                ?>
            </small>
            <small class="ms-auto"><a href="/game-igdb/<?= Html::escape($igdbPageSlug); ?>">Wrong IGDB game?</a> &bull;
            <?php
            if ($igdbGameInfo->url !== '') {
                ?>
                <a href="<?= Html::escape($igdbGameInfo->url); ?>" target="_blank"
                    rel="noopener noreferrer">Data from IGDB</a></small>
                <?php
            } else {
                ?>
                Data from IGDB</small>
                <?php
            }
            ?>
        </div>
    </div>
    <?php
} elseif (!isset($igdbSubmissionPage)) {
    ?>
    <div class="text-end mb-3">
        <small><a class="link-secondary" href="/game-igdb/<?= Html::escape($igdbPageSlug); ?>">Missing game
            info? Suggest the IGDB game</a></small>
    </div>
    <?php
}
