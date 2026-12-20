<?php

declare(strict_types=1);

use PSN100\DateDurationSummary;
use PSN100\GameHeaderService;
use PSN100\GameLeaderboardPlayerNotFoundException;
use PSN100\GameNotFoundException;
use PSN100\GamePage;
use PSN100\GameService;
use PSN100\GameTrophyFilter;
use PSN100\GameTrophySort;
use PSN100\Html;
use PSN100\Igdb\IgdbGameInfoService;
use PSN100\TrophyRarityFormatter;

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
        $utility,
        (int) $gameId,
        $_GET ?? [],
        isset($player) ? (string) $player : null
    );
} catch (GameNotFoundException) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
} catch (GameLeaderboardPlayerNotFoundException $exception) {
    $slug = $utility->slugify($exception->getGameName());
    header("Location: /game/" . $exception->getGameId() . "-" . $slug, true, 303);
    die();
}

$game = $gamePage->getGame();
$gameSlug = $game->getId() . '-' . $utility->slugify($game->getName());
$encodedGamePlayer = isset($player) ? '/' . rawurlencode((string) $player) : '';
$gameHeaderData = $gamePage->getGameHeaderData();
$sort = $gamePage->getSort();
$accountId = $gamePage->getPlayerAccountId();
$gamePlayer = $gamePage->getGamePlayer();
$gameTrophyFilter = GameTrophyFilter::fromQueryParameters($_GET ?? [], $accountId !== null);
$metaData = $gamePage->createMetaData();
$title = $gamePage->getPageTitle();
$trophyRarityFormatter = new TrophyRarityFormatter();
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
                <div class="btn-group">
                    <a class="btn btn-primary active"
                        href="/game/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Trophies</a>
                    <a class="btn btn-outline-primary"
                        href="/game-leaderboard/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Leaderboard</a>
                    <a class="btn btn-outline-primary"
                        href="/game-recent-players/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">Recent
                        Players</a>
                    <a class="btn btn-outline-primary"
                        href="/game-history/<?= Html::escape($gameSlug . $encodedGamePlayer); ?>">History</a>
                </div>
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
                    $trophyGroupId = $trophyGroup->getId();
                    $trophyGroupPlayer = $gamePage->getTrophyGroupPlayer($trophyGroupId);

                    $previousTimeStamp = null;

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
                                                    src="/img/group/<?= Html::escape($trophyGroup->getIconPath()); ?>"
                                                    alt="<?= Html::escape($trophyGroup->getName()); ?>">
                                            </div>
                                            
                                            <div>
                                                <b><?= Html::escape($trophyGroup->getName()); ?></b><br>
                                                <?= $trophyGroup->getDetail() |> Html::escape(...) |> nl2br(...); ?>
                                            </div>

                                            <div class="ms-auto">
                                                <?php
                                                if ($trophyGroupPlayer !== null) {
                                                    $bronzeEarned = $trophyGroupPlayer->getBronzeCount();
                                                    $silverEarned = $trophyGroupPlayer->getSilverCount();
                                                    $goldEarned = $trophyGroupPlayer->getGoldCount();
                                                    $platinumEarned = $trophyGroupPlayer->getPlatinumCount();
                                                    $progress = $trophyGroupPlayer->getProgress();
                                                    if ($trophyGroup->isDefaultGroup()) {
                                                        ?>
                                                        <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                                            <span class="trophy-platinum"><?= $platinumEarned; ?>/<?=
                                                                $trophyGroup->getPlatinumCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-gold.svg" alt="Gold"
                                                            height="18">
                                                            <span class="trophy-gold"><?= $goldEarned; ?>/<?=
                                                                $trophyGroup->getGoldCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-silver.svg" alt="Silver"
                                                            height="18">
                                                            <span class="trophy-silver"><?= $silverEarned; ?>/<?=
                                                                $trophyGroup->getSilverCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-bronze.svg" alt="Bronze"
                                                            height="18">
                                                            <span class="trophy-bronze"><?= $bronzeEarned; ?>/<?=
                                                                $trophyGroup->getBronzeCount();
                                                            ?></span>
                                                        <?php
                                                    } else {
                                                        ?>
                                                        <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                                            <span class="trophy-gold"><?= $goldEarned; ?>/<?=
                                                                $trophyGroup->getGoldCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-silver.svg" alt="Silver"
                                                            height="18">
                                                            <span class="trophy-silver"><?= $silverEarned; ?>/<?=
                                                                $trophyGroup->getSilverCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-bronze.svg" alt="Bronze"
                                                            height="18">
                                                            <span class="trophy-bronze"><?= $bronzeEarned; ?>/<?=
                                                                $trophyGroup->getBronzeCount();
                                                            ?></span>
                                                        <?php
                                                    }
                                                    ?>
                                                    <div>
                                                        <div class="progress mt-1" role="progressbar"
                                                            aria-label="Player trophy progress"
                                                            aria-valuenow="<?= $progress; ?>" aria-valuemin="0"
                                                            aria-valuemax="100">
                                                            <div class="progress-bar"
                                                                style="width: <?= $progress; ?>%"><?=
                                                                    $progress;
                                                                ?>%</div>
                                                        </div>
                                                    </div>
                                                    <?php
                                                } else {
                                                    if ($trophyGroup->isDefaultGroup()) {
                                                        ?>
                                                        <img src="/img/trophy-platinum.svg" alt="Platinum" height="18">
                                                            <span class="trophy-platinum"><?=
                                                                $trophyGroup->getPlatinumCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-gold.svg" alt="Gold"
                                                            height="18">
                                                            <span class="trophy-gold"><?=
                                                                $trophyGroup->getGoldCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-silver.svg" alt="Silver"
                                                            height="18">
                                                            <span class="trophy-silver"><?=
                                                                $trophyGroup->getSilverCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-bronze.svg" alt="Bronze"
                                                            height="18">
                                                            <span class="trophy-bronze"><?=
                                                                $trophyGroup->getBronzeCount();
                                                            ?></span>
                                                        <?php
                                                    } else {
                                                        ?>
                                                        <img src="/img/trophy-gold.svg" alt="Gold" height="18">
                                                            <span class="trophy-gold"><?=
                                                                $trophyGroup->getGoldCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-silver.svg" alt="Silver"
                                                            height="18">
                                                            <span class="trophy-silver"><?=
                                                                $trophyGroup->getSilverCount();
                                                            ?></span>
                                                            &bull; <img src="/img/trophy-bronze.svg" alt="Bronze"
                                                            height="18">
                                                            <span class="trophy-bronze"><?=
                                                                $trophyGroup->getBronzeCount();
                                                            ?></span>
                                                        <?php
                                                    }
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
                                $trophyRows = $gamePage->getTrophyRows($trophyGroupId);

                                foreach ($trophyRows as $trophyRow) {
                                    if (!$gameTrophyFilter->shouldDisplayTrophy($trophyRow)) {
                                        continue;
                                    }

                                    $rowAttributes = $trophyRow->getRowAttributes($accountId);
                                    $trophyLink = $trophyRow->getTrophyLink(isset($player) ? (string) $player : null);
                                    $trophyTypeColor = $trophyRow->getTypeColor();

                                    $earnedCellStyles = [];
                                    $earnedCellClasses = [];

                                    if (preg_match('/^#([0-9a-fA-F]{6})$/', $trophyTypeColor, $matches)) {
                                        $trophyTypeColor = '#' . $matches[1];

                                        if ($accountId !== null && $trophyRow->isEarned()) {
                                            $trophyTypeColor .= '60';
                                        }
                                    }

                                    $earnedCellClasses[] = 'trophy-earned-cell';
                                    $earnedCellStyles[] = '--trophy-earned-color: ' . $trophyTypeColor;

                                    $earnedCellStyle = implode('; ', $earnedCellStyles);
                                    $earnedCellClass = implode(' ', $earnedCellClasses);
                                    ?>
                                    <tr scope="row"<?= $rowAttributes; ?>>
                                        <td style="width: 5rem;">
                                            <div>
                                                <img
                                                    class="card-img object-fit-scale"
                                                    style="height: 5rem;"
                                                    src="/img/trophy/<?= Html::escape($trophyRow->getIconPath()); ?>"
                                                    alt="<?= Html::escape($trophyRow->getName()); ?>"
                                                >
                                            </div>
                                        </td>

                                        <td class="w-auto">
                                            <div class="vstack">
                                                <span>
                                                    <a
                                                        class="link-underline link-underline-opacity-0
                                                            link-underline-opacity-100-hover"
                                                        href="<?= Html::escape($trophyLink); ?>"
                                                    >
                                                        <b><?= Html::escape($trophyRow->getName()); ?></b>
                                                    </a>
                                                </span>
                                                <?= $trophyRow->getDetail() |> Html::escape(...) |> nl2br(...); ?>
                                                <?php
                                                $progressDisplay = $trophyRow->getProgressDisplay();
                                                if ($progressDisplay !== null) {
                                                    echo '<span>' . Html::escape($progressDisplay) . '</span>';
                                                }

                                                if ($trophyRow->hasReward()) {
                                                    $rewardName = Html::escape((string) $trophyRow->getRewardName());
                                                    $rewardImageUrl = Html::escape(
                                                        (string) $trophyRow->getRewardImageUrl()
                                                    );
                                                    echo "<span>Reward: <a class='link-underline"
                                                        . " link-underline-opacity-0 link-underline-opacity-100-hover'"
                                                        . " href='/img/reward/{$rewardImageUrl}'>"
                                                        . $rewardName
                                                        . '</a></span>';
                                                }
                                                ?>
                                            </div>
                                        </td>

                                        <td class="w-auto text-center
                                            align-middle<?= $earnedCellClass !== '' ? ' ' . $earnedCellClass
                                                : ''; ?>"<?=
                                                    $earnedCellStyle !== '' ? ' style="'
                                                        . Html::escape($earnedCellStyle) . '"' : '';
?>>
                                            <?php
                                            if ($accountId !== null && $trophyRow->isEarned()) {
                                                $earnedElementId = $trophyRow->getEarnedElementId();
                                                ?>
                                                <span
                                                    class="js-localized-date"
                                                    style="text-wrap: nowrap;"
                                                    <?php if ($trophyRow->hasRecordedEarnedDate()) { ?>
                                                    data-timestamp="<?= Html::escape($trophyRow->getEarnedDate()); ?>"
                                                    data-line-break="1"
                                                    <?php } elseif ($trophyRow->shouldDisplayNoTimestampMessage()) { ?>
                                                    data-fallback="No Timestamp"
                                                    <?php } ?>
                                                ></span>
                                                <?php
                                                if (
                                                    $sort === GameTrophySort::Date
                                                    && $previousTimeStamp !== null
                                                    && $trophyRow->hasRecordedEarnedDate()
                                                ) {
                                                    try {
                                                        $start = new DateTimeImmutable($previousTimeStamp);
                                                        $end = new DateTimeImmutable($trophyRow->getEarnedDate());
                                                        $completionTimes = DateDurationSummary::format($start, $end);

                                                        if ($completionTimes !== null) {
                                                            echo '<br>(+' . Html::escape($completionTimes) . ')';
                                                        }
                                                    } catch (DateMalformedStringException) {
                                                    }
                                                }
                                                if ($sort === GameTrophySort::Date) {
                                                    $previousTimeStamp = $trophyRow->hasRecordedEarnedDate()
                                                        ? $trophyRow->getEarnedDate()
                                                        : null;
                                                }
                                            }
                                            ?>
                                        </td>

                                        <td style="width: 5rem;" class="text-center align-middle">
                                            <?php
                                            $metaRarity = $trophyRarityFormatter->formatMeta(
                                                $trophyRow->getRarityPercent(),
                                                $trophyRow->getStatus()
                                            );

                                            $metaContent = $metaRarity->isUnobtainable()
                                                ? $metaRarity->renderSpan('<br>', true)
                                                : $metaRarity->renderSpan();
                                            ?>
                                            <div class="vstack gap-2">
                                                <div><?= $metaContent; ?></div>
                                            </div>
                                        </td>

                                        <td style="width: 5rem;" class="text-center align-middle">
                                            <?php
                                            $inGameRarity = $trophyRarityFormatter->formatInGame(
                                                $trophyRow->getInGameRarityPercent(),
                                                $trophyRow->getStatus()
                                            );

                                            $inGameContent = $inGameRarity->isUnobtainable()
                                                ? $inGameRarity->renderSpan('<br>', true)
                                                : $inGameRarity->renderSpan();
                                            ?>
                                            <div class="vstack gap-2">
                                                <div><?= $inGameContent; ?></div>
                                            </div>
                                        </td>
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
