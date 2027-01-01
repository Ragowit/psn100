<?php

declare(strict_types=1);

use PSN100\Game\Game;
use PSN100\Game\GameDetails;
use PSN100\Game\GamePlayer;
use PSN100\GameHeaderService;
use PSN100\GameMessageSanitizer;
use PSN100\Html;
use PSN100\Igdb\IgdbGameInfoService;
use PSN100\Igdb\IgdbGameListFilter;
use PSN100\RouteName;

/**
 * The upper part of the pages of a game.
 *
 * @var PDO $database
 * @var RouteName $route
 * @var GameDetails $game
 * @var GamePlayer|null $gamePlayer whose trophies the page shows
 */

$gameHeaderService = new GameHeaderService($database, igdbGameInfoService: new IgdbGameInfoService($database));
$gameHeaderData = $gameHeaderService->buildHeaderData($game);
$playerOnlineId = $gamePlayer?->onlineId;
$playerProgress = $gamePlayer?->progress;
$renderGameLink = static fn (Game $other, ?string $text = null): string => sprintf(
    '<a href="%s">%s</a>',
    Html::escape($other->getPath($playerOnlineId)),
    Html::escape($text ?? $other->name)
);
$joinLinks = static function (array $links): string {
    $lastLink = array_pop($links);

    return match (count($links)) {
        0 => $lastLink,
        1 => "{$links[0]} and {$lastLink}",
        default => implode(', ', $links) . ", and {$lastLink}",
    };
};

// Each alert is [its kind, its text as HTML].
$alerts = [];

if ($gameHeaderData->parentGame !== null) {
    $alerts[] = ['warning', "This game has been merged into {$renderGameLink($gameHeaderData->parentGame)}. Earned"
        . ' trophies in this entry will not be accounted for on any leaderboard.'];
}

if ($gameHeaderData->unobtainableTrophyCount > 0) {
    $alerts[] = ['warning', "This game has {$gameHeaderData->unobtainableTrophyCount} unobtainable "
        . ($gameHeaderData->unobtainableTrophyCount === 1 ? 'trophy' : 'trophies') . '.'];
}

foreach ($gameHeaderData->psnpPlusNotes as $note) {
    $versionLinks = array_map(
        static fn (Game $version): string => $renderGameLink($version, $version->getVersionLabel()),
        $note->versions
    );
    $about = $versionLinks === [] ? '' : " for {$joinLinks($versionLinks)}";
    $alerts[] = ['info', "<strong>PSNP+ note{$about}:</strong> {$note->render()}"];
}

$statusWarning = $game->status->warningMessage();
if ($statusWarning !== null) {
    $statusWarning = Html::escape($statusWarning);

    if ($gameHeaderData->replacements !== []) {
        $replacementLinks = $joinLinks(array_map($renderGameLink, $gameHeaderData->replacements));
        $statusWarning .= " Please play {$replacementLinks} instead.";
    }

    $alerts[] = ['warning', $statusWarning];
}

if ($game->message !== '') {
    $alerts[] = ['warning', GameMessageSanitizer::sanitize($game->message)];
}

// The other games that belong to this one, by the text on the button.
$relatedGames = array_filter([
    'Stacks' => $gameHeaderData->stacks,
    'Replaces' => $gameHeaderData->replacedGames,
]);
?>
<div class="row">
    <?php foreach ($alerts as [$alertKind, $alertText]) { ?>
        <div class="col-12">
            <div class="alert alert-<?= $alertKind; ?>" role="alert"><?= $alertText; ?></div>
        </div>
    <?php } ?>
</div>

<div class="bg-body-tertiary p-3 rounded mb-3">
    <div class="row">
        <div class="col-12 col-lg-2">
            <img class="card-img object-fit-scale" style="height: 11.5rem;"
                src="<?= Html::escape($game->getIconPath()); ?>" alt="<?= Html::escape($game->name); ?>">
        </div>

        <div class="col-12 col-lg-6">
            <div class="vstack gap-3">
                <div class="hstack">
                    <div>
                        <h1><?= Html::escape($game->name); ?></h1>
                    </div>

                    <?php if ($relatedGames !== []) { ?>
                        <div class="hstack gap-2 ms-auto align-self-start">
                            <?php foreach ($relatedGames as $relation => $games) { ?>
                                <div class="dropdown">
                                    <button class="btn btn-primary dropdown-toggle" type="button"
                                        data-bs-toggle="dropdown" aria-expanded="false">
                                        <?= $relation; ?> (<?= count($games); ?>)
                                    </button>
                                    <ul class="dropdown-menu">
                                        <?php foreach ($games as $relatedGame) { ?>
                                            <li>
                                                <a class="dropdown-item"
                                                    href="<?= Html::escape($relatedGame->getPath($playerOnlineId)); ?>">
                                                    <?= Html::escape($relatedGame->name); ?>
                                                    <span class="badge rounded-pill text-bg-primary"><?=
                                                        Html::escape($relatedGame->platform);
                                                    ?></span>
                                                    <?php if ($relatedGame->region !== null) { ?>
                                                        <span class="badge rounded-pill text-bg-primary"><?=
                                                            Html::escape($relatedGame->region);
                                                        ?></span>
                                                    <?php } ?>
                                                </a>
                                            </li>
                                        <?php } ?>
                                    </ul>
                                </div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>

                <div><?= $game->renderPlatforms(); ?></div>

                <div>
                    Version: <?= Html::escape($game->setVersion); ?>
                    <?php if ($game->region !== null) { ?>
                        <span class="badge rounded-pill text-bg-primary"><?= Html::escape($game->region); ?></span>
                    <?php } ?>
                </div>

                <div>
                    <?php if ($playerOnlineId !== null) { ?>
                        <small>Viewing as <a class="link-underline link-underline-opacity-0
                            link-underline-opacity-100-hover"
                            href="<?= Html::escape(RouteName::Player->getPath($playerOnlineId)); ?>"><?=
                                Html::escape($playerOnlineId);
                            ?></a></small>
                    <?php } ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="vstack gap-3 bg-dark-subtle rounded p-3 h-100">
                <div class="text-center">
                    <?= $playerProgress === null
                        ? $game->trophies->render()
                        : $playerProgress->trophies->render($game->trophies); ?>
                </div>

                <?php if ($playerProgress !== null) { ?>
                    <div>
                        <?= $playerProgress->renderBar(); ?>

                        <?php if ($playerProgress->isCompleted()) { ?>
                            <div class="text-center mt-2">
                                <span class="badge rounded-pill text-bg-success"
                                    title="Player has completed this game to 100%!">Completed!</span>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>

                <div class="text-center">
                    <?= number_format($game->ownersCompleted); ?> of
                        <?= number_format($game->owners); ?> players (<?= $game->difficulty; ?>%) have 100%
                        this game.
                </div>

                <div class="text-center">
                    <?= $game->isCounted()
                        ? number_format($game->rarityPoints) . ' Rarity Points<br>'
                            . number_format($game->inGameRarityPoints) . ' Difficulty Points'
                        : $game->renderStatus(); ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$igdbGameInfo = $gameHeaderData->igdbGameInfo;
$igdbPagePath = RouteName::GameIgdb->getPath($game->getSlug(), $playerOnlineId);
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
            <small class="ms-auto"><a href="<?= Html::escape($igdbPagePath); ?>">Wrong IGDB game?</a> &bull;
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
} elseif ($route !== RouteName::GameIgdb) {
    ?>
    <div class="text-end mb-3">
        <small><a class="link-secondary" href="<?= Html::escape($igdbPagePath); ?>">Missing game
            info? Suggest the IGDB game</a></small>
    </div>
    <?php
}
