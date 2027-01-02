<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\PlayerCountryCode;
use PSN100\RouteName;
use PSN100\ScanLog\ScanLog;

/**
 * The scan log. It is a part of the About page, and scan_log_poll.php sends it again while the page is open.
 *
 * @var ScanLog $scanLog
 */

$linkClass = 'link-underline link-underline-opacity-0 link-underline-opacity-100-hover';
?>
<div id="scan-log" class="bg-body-tertiary p-3 rounded">
    <h2>Scan Log</h2>
    <p>
        <?= number_format($scanLog->countScannedPlayers()); ?> players were scanned in the last 24 hours, and
        <?= number_format($scanLog->countNewPlayers()); ?> new players added to the leaderboards this week!
    </p>

    <div class="table-responsive-xxl">
        <table class="table">
            <thead>
                <tr class="text-uppercase">
                    <th scope="col" class="text-center">Rank</th>
                    <th scope="col" class="text-center">Updated</th>
                    <th scope="col">User</th>
                    <th scope="col" class="text-center" style="width: 75px;">Level</th>
                </tr>
            </thead>

            <tbody>
                <?php
                foreach ($scanLog->getLatestPlayers() as $scannedPlayer) {
                    $player = $scannedPlayer->player;
                    $playerPath = Html::escape(RouteName::Player->getPath($player->onlineId));
                    $countryName = Html::escape(PlayerCountryCode::getName($player->country));
                    ?>
                    <tr data-scan="<?= Html::escape("{$player->onlineId} {$scannedPlayer->scannedAt}"); ?>">
                        <th scope="row" class="align-middle text-center">
                            <?= $scannedPlayer->rank ?? 'N/A'; ?>
                            <?= $scannedPlayer->rank === null ? '' : $player->renderHiddenMark(); ?>
                            <br>
                            <?= $scannedPlayer->renderRemark(); ?>
                        </th>
                        <td class="align-middle text-center js-localized-date"
                            data-timestamp="<?= Html::escape($scannedPlayer->scannedAt); ?>"
                            data-time-style="medium"></td>
                        <td class="align-middle">
                            <div class="hstack gap-3">
                                <div>
                                    <a href="<?= $playerPath; ?>" aria-label="<?= Html::escape($player->onlineId); ?>">
                                        <img src="/thumbnail/avatar/<?= Html::escape($player->avatarUrl); ?>"
                                            loading="lazy" alt="" height="50" width="50">
                                    </a>
                                </div>

                                <div>
                                    <a class="<?= $linkClass; ?>" style="white-space: nowrap;"
                                        href="<?= $playerPath; ?>"><?= Html::escape($player->onlineId); ?></a>
                                </div>

                                <div class="ms-auto">
                                    <img src="/img/country/<?= Html::escape($player->country); ?>.svg" loading="lazy"
                                        alt="<?= $countryName; ?>" title="<?= $countryName; ?>" height="50" width="50"
                                        style="border-radius: 50%;">
                                </div>
                            </div>
                        </td>
                        <td class="align-middle text-center"><?= $scannedPlayer->level?->render() ?? 'N/A'; ?></td>
                    </tr>
                    <?php
                }
                ?>
            </tbody>
        </table>
    </div>
</div>
