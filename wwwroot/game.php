<?php

declare(strict_types=1);

use PSN100\DateDurationSummary;
use PSN100\GameHeaderService;
use PSN100\GameLeaderboardPlayerNotFoundException;
use PSN100\GameNavigationRenderer;
use PSN100\GameNotFoundException;
use PSN100\GamePage;
use PSN100\GameService;
use PSN100\GameTrophyFilter;
use PSN100\GameTrophySort;
use PSN100\Html;
use PSN100\Igdb\IgdbGameInfoService;
use PSN100\RarityScale;
use PSN100\RouteName;
use PSN100\Slug;

if (!isset($gameId)) {
    header("Location: /game/", true, 303);
    die();
}

$gameService = new GameService($database);
$gameHeaderService = new GameHeaderService($database, igdbGameInfoService: new IgdbGameInfoService($database));

try {
    $gamePage = new GamePage(
        $gameService,
        $gameHeaderService,
        (int) $gameId,
        $_GET ?? [],
        isset($player) ? (string) $player : null
    );
} catch (GameNotFoundException) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
} catch (GameLeaderboardPlayerNotFoundException $exception) {
    $slug = Slug::create($exception->getGameId(), $exception->getGameName());
    header('Location: ' . RouteName::Game->getPath($slug), true, 303);
    die();
}

$game = $gamePage->getGame();
$gameSlug = $game->getSlug();
$gameHeaderData = $gamePage->getGameHeaderData();
$sort = $gamePage->getSort();
$accountId = $gamePage->getPlayerAccountId();
$gamePlayer = $gamePage->getGamePlayer();
$gameTrophyFilter = GameTrophyFilter::fromQueryParameters($_GET ?? [], $accountId !== null);
$metaData = $gamePage->createMetaData();
$title = $gamePage->getPageTitle();
require_once("header.php");
?>

<main class="container">
    <?php
    require_once("game_header.php");
    ?>

    <div class="p-3">
        <div class="row">
            <div class="col-12 col-lg-3">
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <?= (new GameNavigationRenderer())->render(
                    RouteName::Game,
                    $gameSlug,
                    isset($player) ? (string) $player : null
                ); ?>
            </div>

            <div class="col-12 col-lg-3 mb-3">
                <form>
                    <div class="input-group d-flex justify-content-end">
                        <?php
                        if (isset($player)) {
                            ?>
                            <button class="btn btn-outline-secondary dropdown-toggle" type="button"
                                data-bs-toggle="dropdown" aria-expanded="false">Filter</button>
                            <ul class="dropdown-menu p-2">
                                <li>
                                    <div class="form-check">
                                        <input class="form-check-input"
                                            type="checkbox"<?=
                                                ($gameTrophyFilter->shouldShowUnearnedOnly() ? " checked" : "")
                                            ?>
                                            value="true" data-auto-submit id="filterUnearnedTrophies"
                                            name="unearned">
                                        <label class="form-check-label" for="filterUnearnedTrophies">
                                            Unearned Trophies
                                        </label>
                                    </div>
                                </li>
                            </ul>
                            <?php
                        }
                        ?>
                        <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                            <option disabled>Sort by...</option>
                            <option value="<?= GameTrophySort::Default->value; ?>"<?=
                                ($sort === GameTrophySort::Default ? " selected" : "");
                            ?>>Default</option>
                            <?php
                            if (isset($player)) {
                                ?>
                                <option value="<?= GameTrophySort::Date->value; ?>"<?=
                                    ($sort === GameTrophySort::Date ? " selected" : "");
                                ?>>Date</option>
                                <?php
                            }
                            ?>
                            <option value="<?= GameTrophySort::Rarity->value; ?>"<?=
                                ($sort === GameTrophySort::Rarity ? " selected" : "");
                            ?>>Rarity</option>
                        </select>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded">
        <div class="row">
            <div class="col-12">
                <?php
                $trophyGroups = $gamePage->getTrophyGroups();
                foreach ($trophyGroups as $trophyGroup) {
                    $trophyGroupId = $trophyGroup->id;
                    $trophyGroupPlayer = $gamePage->getTrophyGroupPlayer($trophyGroupId);

                    $previousDate = null;

                    if (!$gameTrophyFilter->shouldDisplayGroup($trophyGroupPlayer)) {
                        continue;
                    }
                    ?>
                    <div class="table-responsive-xxl">
                        <table class="table" id="<?= Html::escape($trophyGroupId); ?>">
                            <thead>
                                <tr>
                                    <th scope="col" colspan="5" class="bg-dark-subtle">
                                        <div class="hstack gap-3">
                                            <div>
                                                <img class="card-img object-fit-cover" style="height: 7rem;"
                                                    src="<?= Html::escape($trophyGroup->getIconPath()); ?>"
                                                    alt="<?= Html::escape($trophyGroup->name); ?>">
                                            </div>

                                            <div>
                                                <b><?= Html::escape($trophyGroup->name); ?></b><br>
                                                <?= $trophyGroup->detail |> Html::escape(...) |> nl2br(...); ?>
                                            </div>

                                            <div class="ms-auto">
                                                <?php
                                                if ($trophyGroupPlayer === null) {
                                                    echo $trophyGroup->trophies->render(
                                                        withPlatinum: $trophyGroup->isBaseGame()
                                                    );
                                                } else {
                                                    echo $trophyGroupPlayer->trophies->render(
                                                        $trophyGroup->trophies,
                                                        $trophyGroup->isBaseGame()
                                                    );
                                                    ?>
                                                    <div class="mt-1"><?= $trophyGroupPlayer->renderBar(); ?></div>
                                                    <?php
                                                }
                                                ?>
                                            </div>
                                        </div>
                                    </th>
                                </tr>

                                <tr>
                                    <th scope="col" class="align-middle">Trophy</th>
                                    <th scope="col" class="w-auto align-middle">Details</th>
                                    <th scope="col" class="text-center align-middle" style="width: 8rem;">
                                        <?php
                                        if ($accountId !== null && isset($player)) {
                                            ?>
                                            Earned On
                                            <?php
                                        }
                                        ?>
                                    </th>
                                    <th scope="col" class="text-center align-middle" style="width: 6rem;">Rarity</th>
                                    <th scope="col" class="text-center align-middle"
                                        style="width: 6rem;">Difficulty</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php
                                foreach ($gamePage->getTrophies($trophyGroupId) as $playerTrophy) {
                                    if (!$gameTrophyFilter->shouldDisplayTrophy($playerTrophy)) {
                                        continue;
                                    }

                                    $trophy = $playerTrophy->trophy;
                                    $warning = $trophy->status->warningMessage();
                                    $rowAttributes = match (true) {
                                        $warning !== null => ' class="table-warning" title="'
                                            . Html::escape($warning) . '"',
                                        $playerTrophy->isEarned => ' class="table-success"',
                                        default => '',
                                    };
                                    $trophyPath = $trophy->getPath(isset($player) ? (string) $player : null);
                                    $earnedColor = $trophy->type->color() . ($playerTrophy->isEarned ? '60' : '');
                                    ?>
                                    <tr<?= $rowAttributes; ?>>
                                        <td style="width: 5rem;">
                                            <img class="card-img object-fit-scale" style="height: 5rem;"
                                                src="<?= Html::escape($trophy->getIconPath()); ?>"
                                                alt="<?= Html::escape($trophy->name); ?>">
                                        </td>

                                        <td class="w-auto">
                                            <a class="link-underline link-underline-opacity-0
                                                link-underline-opacity-100-hover"
                                                href="<?= Html::escape($trophyPath); ?>"><b><?=
                                                    Html::escape($trophy->name);
                                                ?></b></a>
                                            <div><?= $playerTrophy->renderDetails(); ?></div>
                                        </td>

                                        <td class="w-auto text-center align-middle trophy-earned-cell"
                                            style="--trophy-earned-color: <?= $earnedColor; ?>">
                                            <?php if ($playerTrophy->isEarned) { ?>
                                                <span class="js-localized-date" style="text-wrap: nowrap;"
                                                    <?php if ($playerTrophy->earnedDate !== null) { ?>
                                                        data-timestamp="<?= Html::escape($playerTrophy->earnedDate); ?>"
                                                        data-line-break="1"
                                                    <?php } else { ?>
                                                        data-fallback="No Timestamp"
                                                    <?php } ?>
                                                ></span>
                                                <?php
                                            }

                                            if ($sort === GameTrophySort::Date && $playerTrophy->isEarned) {
                                                $timeSincePrevious = $previousDate === null
                                                    || $playerTrophy->earnedDate === null
                                                        ? null
                                                        : DateDurationSummary::format(
                                                            new DateTimeImmutable($previousDate),
                                                            new DateTimeImmutable($playerTrophy->earnedDate)
                                                        );
                                                $previousDate = $playerTrophy->earnedDate;

                                                if ($timeSincePrevious !== null) {
                                                    echo '<br>(+' . Html::escape($timeSincePrevious) . ')';
                                                }
                                            }
                                            ?>
                                        </td>

                                        <?php foreach (RarityScale::cases() as $rarityScale) { ?>
                                            <td style="width: 5rem;" class="text-center align-middle"><?=
                                                $trophy->renderRarity($rarityScale);
                                            ?></td>
                                        <?php } ?>
                                    </tr>
                                    <?php
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                    <?php
                }
                ?>
            </div>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
