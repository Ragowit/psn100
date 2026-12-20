<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerAdvisorPageContext;
use PSN100\PlayerAdvisorSort;
use PSN100\PlayerPageAccessGuard;
use PSN100\PlayerPlatformFilterRenderer;
use PSN100\PlayerUrlBuilder;

$playerPageAccessGuard = PlayerPageAccessGuard::fromAccountId($accountId ?? null);
$accountId = $playerPageAccessGuard->requireAccountId();

$playerAdvisorPageContext = PlayerAdvisorPageContext::fromGlobals(
    $database,
    $utility,
    $player,
    (int) $accountId,
    $_GET ?? []
);

$playerAdvisorPage = $playerAdvisorPageContext->getPlayerAdvisorPage();
$playerSummary = $playerAdvisorPageContext->getPlayerSummary();
$playerAdvisorFilter = $playerAdvisorPageContext->getFilter();
$page = $playerAdvisorPage->getCurrentPage();
$limit = $playerAdvisorPage->getPageSize();
$offset = $playerAdvisorPage->getOffset();
$totalTrophies = $playerAdvisorPage->getTotalTrophies();
$advisableTrophies = $playerAdvisorPage->getAdvisableTrophies();
$totalPages = $playerAdvisorPage->getTotalPages();
$filterParameters = $playerAdvisorPage->getFilterParameters();
$trophyRarityFormatter = $playerAdvisorPageContext->getTrophyRarityFormatter();
$playerNavigation = $playerAdvisorPageContext->getPlayerNavigation();
$platformFilterOptions = $playerAdvisorPageContext->getPlatformFilterOptions();
$platformFilterRenderer = PlayerPlatformFilterRenderer::createDefault();
$playerStatusNotice = $playerAdvisorPageContext->getPlayerStatusNotice();
$playerOnlineId = $playerAdvisorPageContext->getPlayerOnlineId();
$rarityColumnLabel = $playerAdvisorFilter->isSort(PlayerAdvisorSort::Difficulty)
    ? 'Difficulty'
    : 'Rarity';

$title = $playerAdvisorPageContext->getTitle();
require_once("header.php");
?>

<main class="container">
    <?php
    require_once("player_header.php");
    ?>

    <div class="p-3">
        <div class="row">
            <div class="col-12 col-lg-3">
                <a class="link-underline link-underline-opacity-0 link-underline-opacity-100-hover text-danger"
                    href="<?= Html::escape(PlayerUrlBuilder::playerReportPath($playerOnlineId)); ?>">Report Player</a>
            </div>

            <div class="col-12 col-lg-6 mb-3 text-center">
                <?php require __DIR__ . '/player_navigation.php'; ?>
            </div>

            <div class="col-12 col-lg-3 mb-3">
                <form>
                    <div class="input-group d-flex justify-content-end">
                        <?= $platformFilterRenderer->renderDropdownControls($platformFilterOptions); ?>

                        <select class="form-select" name="sort" aria-label="Sort by" data-auto-submit>
                            <option disabled>Sort by...</option>
                            <option value="<?=
                                PlayerAdvisorSort::Difficulty->value;
                            ?>"<?php if ($playerAdvisorFilter->isSort(PlayerAdvisorSort::Difficulty)) {
                                echo ' selected';
                            } ?>>Difficulty</option>
                            <option value="<?=
                                PlayerAdvisorSort::Rarity->value;
                            ?>"<?php if ($playerAdvisorFilter->isSort(PlayerAdvisorSort::Rarity)) {
                                echo ' selected';
                            } ?>>Rarity</option>
                        </select>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 mb-3">
            <div class="bg-body-tertiary p-3 rounded">
                <div class="table-responsive-xxl">
                    <table class="table">
                        <thead>
                            <tr class="text-uppercase">
                                <th scope="col" class="text-center">Game</th>
                                <th scope="col">Trophy</th>
                                <th scope="col" class="text-center">Platform</th>
                                <th scope="col" class="text-center"><?= Html::escape($rarityColumnLabel); ?></th>
                                <th scope="col" class="text-center">Type</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php
                            if ($playerStatusNotice !== null) {
                                ?>
                                <tr>
                                    <td colspan="5"
                                        class="text-center"><h3><?= $playerStatusNotice->getMessage(); ?></h3></td>
                                </tr>
                                <?php
                            } else {
                                foreach ($advisableTrophies as $trophy) {
                                    $gameLink = $trophy->getGameLink($playerOnlineId);
                                    $trophyLink = $trophy->getTrophyLink($playerOnlineId);
                                    $progressLabel = $trophy->getProgressTargetLabel();
                                    ?>
                                    <tr>
                                        <td scope="row" class="text-center align-middle">
                                            <a href="/game/<?= Html::escape($gameLink); ?>">
                                                <?php $gameName = Html::escape($trophy->getGameName()); ?>
                                                <img src="/img/title/<?= Html::escape($trophy->getGameIconUrl()); ?>"
                                                    alt="<?= $gameName; ?>" title="<?= $gameName; ?>"
                                                    style="width: 10rem;" />
                                            </a>
                                        </td>
                                        <td class="align-middle">
                                            <div class="hstack gap-3">
                                                <div class="d-flex align-items-center justify-content-center">
                                                    <a href="/trophy/<?= Html::escape($trophyLink); ?>">
                                                        <?php $trophyName = Html::escape($trophy->getTrophyName()); ?>
                                                        <img src="/img/trophy/<?=
                                                            Html::escape($trophy->getTrophyIconUrl());
                                                        ?>"
                                                            alt="<?= $trophyName; ?>" title="<?= $trophyName; ?>"
                                                            style="width: 5rem;" />
                                                    </a>
                                                </div>

                                                <div>
                                                    <div class="vstack">
                                                        <span>
                                                            <a class="link-underline link-underline-opacity-0
                                                                link-underline-opacity-100-hover"
                                                                href="/trophy/<?= Html::escape($trophyLink); ?>">
                                                                <b><?= $trophyName; ?></b>
                                                            </a>
                                                        </span>
                                                        <?= $trophy->getTrophyDetail() |> Html::escape(...)
                                                            |> nl2br(...); ?>
                                                        <?php
                                                        if ($progressLabel !== null) {
                                                            echo '<br><b>' . Html::escape($progressLabel) . '</b>';
                                                        }

                                                        if ($trophy->hasReward()) {
                                                            $rewardName = Html::escape(
                                                                (string) $trophy->getRewardName()
                                                            );
                                                            $rewardImage = Html::escape(
                                                                (string) $trophy->getRewardImageUrl()
                                                            );
                                                            echo "<br>Reward: <a href='/img/reward/{$rewardImage}'>"
                                                                . "{$rewardName}</a>";
                                                        }
                                                        ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-center align-middle">
                                            <div class="vstack gap-1">
                                                <?php
                                                foreach ($trophy->getPlatforms() as $platform) {
                                                    echo '<span class="badge rounded-pill text-bg-primary p-2">'
                                                        . Html::escape($platform) . '</span> ';
                                                }
                                                ?>
                                            </div>
                                        </td>
                                        <td class="text-center align-middle">
                                        <?php
                                        $rarityPercent = $playerAdvisorFilter->isSort(PlayerAdvisorSort::Difficulty)
                                            ? $trophy->getInGameRarityPercent()
                                            : $trophy->getRarityPercent();
                                        $trophyRarity = $trophyRarityFormatter->format($rarityPercent);
                                        echo $trophyRarity->renderSpan();
                                        ?>
                                        </td>
                                        <td class="text-center align-middle">
                                            <img src="<?= Html::escape($trophy->getTrophyType()->iconPath()); ?>"
                                                alt="<?= Html::escape($trophy->getTrophyType()->label()); ?>"
                                                title="<?= Html::escape($trophy->getTrophyType()->label()); ?>"
                                                height="50" />
                                        </td>
                                    </tr>
                                    <?php
                                }
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <p class="text-center">
                <?= ($totalTrophies === 0 ? '0' : $offset + 1); ?>-<?= min($offset + $limit, $totalTrophies); ?> of
                    <?= number_format($totalTrophies); ?>
            </p>
        </div>
        <div class="col-12">
            <?= $paginationRenderer->render(
                $page,
                $totalPages,
                static fn (int $pageNumber): array => [
                    ...$filterParameters,
                    'page' => (string) $pageNumber,
                ],
                'Player log navigation'
            ); ?>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
