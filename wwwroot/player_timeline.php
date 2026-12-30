<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\Player;
use PSN100\PlayerNotices;
use PSN100\PlayerPage;
use PSN100\PlayerSummaryService;
use PSN100\PlayerTimelineLayout;
use PSN100\PlayerTimelineService;
use PSN100\PlayerTimelineView;

/**
 * When a player has played each game.
 *
 * @var PDO $database
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$view = PlayerTimelineView::fromQuery($_GET);
$timeline = new PlayerTimelineService($database)->getTimelineData($player, $view);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);
$restriction = PlayerNotices::getRestriction($player);
$pixelsPerDay = 5;

$title = "{$player->onlineId}'s Timeline ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <?php require_once("player_header.php"); ?>

    <div class="p-3">
        <div class="row">
            <?php require __DIR__ . '/player_menu.php'; ?>

            <div class="col-12 col-lg-3 mb-3 text-center text-lg-end">
                <?php if ($restriction === null) { ?>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Timeline view">
                        <?php foreach (PlayerTimelineView::cases() as $choice) { ?>
                            <a class="btn <?= $choice === $view ? 'btn-primary active' : 'btn-outline-primary'; ?>"
                                href="?<?= Html::escape(http_build_query($choice->getQuery())); ?>"><?=
                                    $choice->getLabel();
                                ?></a>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <div class="row">
        <?php if ($restriction !== null) { ?>
            <div class="col-12 text-center">
                <h3><?= $restriction; ?></h3>
            </div>
        <?php } elseif ($timeline === null) { ?>
            <div class="col-12">No trophies, thus no timeline to show.</div>
        <?php } else { ?>
            <div class="col-12">
        <style>
            div.timeline
            {
                height: 650px;
            }
            div.timeline ul
            {
                white-space: nowrap;
            }
            div.timeline li
            {
                display: inline-block;
            }
            ul
            {
                line-height: 30px;
                margin: 0;
                padding: 0;
            }
            ul.legend li span
            {
                background-color: #cfe2ff;
                border-bottom-width: 1px;
                border-bottom-style: solid;
                border-bottom-color: #000;
                border-right-width: 1px;
                border-right-style: solid;
                border-right-color: #000;
                color: #000;
                display: block;
                padding-left: 5px;
            }
            ul.timelinerow
            {
                height: 30px;
                margin-top: 1px;
            }
            ul.timelinerow li a
            {
                display: block;
                margin-right: 1px;
                overflow: hidden;
                padding-left: 3px;
            }
            ul.timelinerow li a.completed
            {
                background-color: #d1e7dd;
                color: #000;
            }
            ul.timelinerow li a.playing
            {
                background-color: #fff3cd;
                color: #000;
            }
            ul.timelinerow li a.stalled
            {
                background-color: #f8d7da;
                color: #000;
            }
        </style>

                <div class="timeline overflow-auto">
                    <ul class="legend">
                        <?php
                        $months = new DatePeriod(
                            $timeline->getStartDate(),
                            new DateInterval('P1M'),
                            $timeline->getEndDate()
                        );

                        foreach ($months as $month) {
                            printf(
                                '<li style="width: %dpx;"><span>%s</span></li>',
                                (int) $month->format('t') * $pixelsPerDay,
                                $month->format('F Y')
                            );
                        }
                        ?>
                    </ul>

                    <?php
                    $today = new DateTimeImmutable('today');

                    $rows = PlayerTimelineLayout::buildRows($timeline->getStartDate(), $timeline->getEntries());

                    foreach ($rows as $row) {
                        echo '<ul class="timelinerow">';

                        foreach ($row as $item) {
                            $entry = $item->getEntry();
                            $description = sprintf(
                                '%s (%s - %s)',
                                $entry->getFullName(),
                                $entry->getFirstTrophyDate()->format('Y-m-d'),
                                $entry->getLastTrophyDate()->format('Y-m-d')
                            );

                            printf(
                                '<li style="margin-left: %dpx; width: %dpx;">'
                                    . '<a class="%s" href="%s" title="%s">%s</a></li>',
                                $item->getOffsetDays() * $pixelsPerDay,
                                $item->getDurationDays() * $pixelsPerDay,
                                $entry->getStatus($today)->cssClass(),
                                Html::escape($entry->getPath($player->onlineId)),
                                Html::escape($description),
                                Html::escape($entry->getLabel())
                            );
                        }

                        echo '</ul>';
                    }
                    ?>
                </div>
            </div>
        <?php } ?>
    </div>
</main>

<?php
require_once("footer.php");
?>
