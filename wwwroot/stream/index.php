<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\IpAddressResolver;
use PSN100\IpSubmissionLockUnavailableException;
use PSN100\PlayerQueueService;
use PSN100\PlayerRepository;

require_once __DIR__ . '/../init.php';

$parameter = static function (string $name): ?string {
    $value = $_GET[$name] ?? null;

    return is_string($value) ? trim($value) : null;
};

// Every refresh asks for a new scan, so that the numbers follow the game being played.
$queuePlayer = static function (string $onlineId) use ($database): void {
    $ipAddress = IpAddressResolver::normalizeForAbuseControls(IpAddressResolver::resolveFromServer($_SERVER));

    try {
        new PlayerQueueService($database)->addPlayerToQueue($onlineId, $ipAddress);
    } catch (IpSubmissionLockUnavailableException) {
        // The overlay is shown anyway, and the next refresh tries again.
    }
};

// A private profile hides its numbers and games here too.
$isVisible = PlayerRepository::IS_VISIBLE_SQL;

$trophyId = $parameter('trophy');
$playerName = $parameter('player');
$progressName = $parameter('progress');

$trophy = false;
$player = false;
$progress = false;

if ($trophyId !== null && ctype_digit($trophyId)) {
    $query = $database->prepare(
        <<<'SQL'
        SELECT
            name,
            detail,
            icon_url
        FROM
            trophy
        WHERE
            id = :trophy_id
        SQL
    );
    $query->bindValue(':trophy_id', (int) $trophyId, PDO::PARAM_INT);
    $query->execute();
    $trophy = $query->fetch(PDO::FETCH_ASSOC);

    $variable = $parameter('variable');

    if ($trophy !== false && $variable !== null) {
        if ($variable === 'name' || $variable === 'detail') {
            echo Html::escape($trophy[$variable]);
        }

        exit;
    }
} elseif ($playerName !== null) {
    $query = $database->prepare(
        <<<SQL
        SELECT
            p.bronze,
            p.silver,
            p.gold,
            p.platinum
        FROM
            player p
        WHERE
            p.online_id = :online_id
            AND {$isVisible}
        SQL
    );
    $query->bindValue(':online_id', $playerName, PDO::PARAM_STR);
    $query->execute();
    $player = $query->fetch(PDO::FETCH_ASSOC);

    if ($player !== false) {
        $queuePlayer($playerName);
    }
} elseif ($progressName !== null) {
    $position = $parameter('position') ?? '';
    $gameOffset = ctype_digit($position) ? max(1, (int) $position) - 1 : 0;

    $query = $database->prepare(
        <<<SQL
        SELECT
            p.bronze AS player_bronze,
            p.silver AS player_silver,
            p.gold AS player_gold,
            p.platinum AS player_platinum,
            tt.name,
            tt.bronze AS total_bronze,
            tt.silver AS total_silver,
            tt.gold AS total_gold,
            tt.platinum AS total_platinum,
            ttp.bronze,
            ttp.silver,
            ttp.gold,
            ttp.platinum,
            ttp.progress
        FROM
            player p
        INNER JOIN
            trophy_title_player ttp
                ON ttp.account_id = p.account_id
        INNER JOIN
            trophy_title tt
                ON tt.np_communication_id = ttp.np_communication_id
        INNER JOIN
            trophy_title_meta ttm
                ON ttm.np_communication_id = ttp.np_communication_id
        WHERE
            p.online_id = :online_id
            AND {$isVisible}
            AND ttm.status <> 2
        ORDER BY
            ttp.last_updated_date DESC,
            ttp.np_communication_id ASC
        LIMIT 1 OFFSET :game_offset
        SQL
    );
    $query->bindValue(':online_id', $progressName, PDO::PARAM_STR);
    $query->bindValue(':game_offset', $gameOffset, PDO::PARAM_INT);
    $query->execute();
    $progress = $query->fetch(PDO::FETCH_ASSOC);

    if ($progress !== false) {
        $queuePlayer($progressName);

        $earnedTrophies = (int) $progress['bronze']
            + (int) $progress['silver']
            + (int) $progress['gold']
            + (int) $progress['platinum'];
        $totalTrophies = (int) $progress['total_bronze']
            + (int) $progress['total_silver']
            + (int) $progress['total_gold']
            + (int) $progress['total_platinum'];
        $progressPercent = min(100, max(0, (int) $progress['progress']));

        if (isset($_GET['trophyprogress']) && $totalTrophies > 0) {
            $progressPercent = intdiv($earnedTrophies * 100, $totalTrophies);
        }

        $showPlayerStats = isset($_GET['stats']);
        $playerFirst = isset($_GET['playerfirst']);
    }
}

$showHelp = !isset($_GET['trophy']) && !isset($_GET['player']) && !isset($_GET['progress']);
$autoRefresh = !isset($_GET['norefresh']) && ($player !== false || $progress !== false);
?>
<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <?php
        // Not a script, because the Content-Security-Policy header blocks inline scripts.
        if ($autoRefresh) {
            ?>
            <meta http-equiv="refresh" content="60">
            <?php
        }
        ?>
        <title>PSN100 Stream Overlay</title>
        <style>
            html,
            body {
                margin: 0;
                width: 100%;
            }

            body {
                background-color: transparent;
                color: white;
                font-family: Amaranth;
                font-weight: bold;
                text-align: center;
            }

            /* Trophy target */
            .trophy-target {
                display: inline-block;
                text-align: left;
            }

            .trophy-target table {
                border-collapse: collapse;
            }

            .trophy-target-title {
                font-size: 25pt;
            }

            .trophy-target-icon {
                height: 100px;
            }

            .trophy-target-content {
                vertical-align: top;
            }

            .trophy-target-name {
                font-size: 18pt;
            }

            .trophy-target-detail {
                font-size: 16pt;
            }

            /* Player trophy stats */
            .player-stats {
                width: 100%;
                border-collapse: collapse;
                text-align: center;
                font-size: 16pt;
            }

            .player-stats td {
                width: 25%;
            }

            .player-stats-row {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 12px;
                font-size: 16pt;
                white-space: nowrap;
            }

            .trophy-platinum {
                color: #667fb2;
            }

            .trophy-gold {
                color: #c2903e;
            }

            .trophy-silver {
                color: #777777;
            }

            .trophy-bronze {
                color: #c46438;
            }

            /* Combined overlay */
            .combined-overlay {
                display: inline-flex;
                flex-direction: column;
                align-items: center;
                gap: 4px;
            }

            /* Game progress */
            .game-progress {
                display: inline-block;
                font-size: 16pt;
            }

            .game-name {
                margin-bottom: 4px;
                font-size: 16pt;
                text-align: center;
                white-space: nowrap;
            }

            .progress-row {
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 8px;
                white-space: nowrap;
            }

            .trophy-count,
            .progress-percent,
            .trophy-detail {
                display: flex;
                align-items: center;
            }

            .trophy-count {
                gap: 4px;
            }

            .trophy-icon {
                width: 18px;
                height: 18px;
                object-fit: contain;
            }

            .trophy-icon-white {
                filter: brightness(0) invert(1);
            }

            .progress-bar {
                width: 70px;
                height: 8px;
                overflow: hidden;
                background: rgba(255, 255, 255, 0.25);
                border-radius: 4px;
            }

            .progress-bar-fill {
                height: 100%;
                background: #b8c0c8;
                border-radius: 4px;
            }

            .trophy-detail {
                font-weight: bold;
            }

            .trophy-detail + .trophy-detail {
                margin-left: -2px;
            }

            /* Help / documentation */
            .overlay-help {
                display: inline-block;
                max-width: 600px;
                margin: 20px;
                padding: 25px 30px;
                color: #dddddd;
                background: rgba(20, 20, 20, 0.95);
                border-radius: 10px;
                text-align: left;
                font-size: 12pt;
                font-weight: normal;
            }

            .overlay-help-title {
                margin-bottom: 15px;
                color: #ffffff;
                text-align: center;
                font-size: 22pt;
                font-weight: bold;
            }

            .overlay-help p {
                text-align: center;
            }

            .overlay-help-option {
                margin: 10px 0;
            }

            .overlay-help-option strong {
                color: #ffffff;
                font-size: 13pt;
            }

            .overlay-help code {
                color: #cccccc;
                font-family: monospace;
                font-size: 11pt;
            }

            .overlay-help a {
                color: #ffffff;
                text-decoration: none;
            }

            .overlay-help a:hover {
                text-decoration: underline;
            }

            .overlay-help-note {
                margin-top: 20px;
                color: #cccccc;
                font-size: 11pt;
            }
        </style>
    </head>
    <body>
        <?php
        if ($trophy !== false) {
            ?>
            <div class="trophy-target">
                <table>
                    <tr>
                        <td colspan="2"><span class="trophy-target-title">Trophy Target</span></td>
                    </tr>
                    <tr>
                        <td>
                            <img
                                src="/img/trophy/<?= Html::escape($trophy['icon_url']); ?>"
                                alt="<?= Html::escape($trophy['name']); ?>"
                                title="<?= Html::escape($trophy['name']); ?>"
                                class="trophy-target-icon"
                            >
                        </td>
                        <td class="trophy-target-content">
                            <span class="trophy-target-name"><?= Html::escape($trophy['name']); ?></span>
                            <br>
                            <span class="trophy-target-detail"><?= nl2br(Html::escape($trophy['detail'])); ?></span>
                        </td>
                    </tr>
                </table>
            </div>
            <?php
        } elseif ($player !== false) {
            ?>
            <div>
                <table class="player-stats">
                    <tr>
                        <td class="trophy-platinum"><?= (int) $player['platinum']; ?></td>
                        <td class="trophy-gold"><?= (int) $player['gold']; ?></td>
                        <td class="trophy-silver"><?= (int) $player['silver']; ?></td>
                        <td class="trophy-bronze"><?= (int) $player['bronze']; ?></td>
                    </tr>
                </table>
            </div>
            <?php
        } elseif ($progress !== false) {
            ?>
            <div class="<?= $showPlayerStats ? 'combined-overlay' : 'game-progress'; ?>">
                <?php if ($showPlayerStats && $playerFirst) { ?>
                    <div class="player-stats-row">
                        <span class="trophy-platinum"><?= (int) $progress['player_platinum']; ?></span>
                        <span class="trophy-gold"><?= (int) $progress['player_gold']; ?></span>
                        <span class="trophy-silver"><?= (int) $progress['player_silver']; ?></span>
                        <span class="trophy-bronze"><?= (int) $progress['player_bronze']; ?></span>
                    </div>
                <?php } ?>

                <div class="game-progress">
                    <?php if (isset($_GET['game'])) { ?>
                        <div class="game-name">
                            <?= Html::escape($progress['name']); ?>
                        </div>
                    <?php } ?>

                    <div class="progress-row">
                        <div class="trophy-count">
                            <img
                                src="/img/trophy-platinum.svg"
                                class="trophy-icon trophy-icon-white"
                                alt="Trophies"
                            >
                            <?= $earnedTrophies; ?>/<?= $totalTrophies; ?>
                        </div>

                        <div class="progress-bar">
                            <div class="progress-bar-fill" style="width: <?= $progressPercent; ?>%;"></div>
                        </div>

                        <div class="progress-percent">
                            <?= $progressPercent; ?>%
                        </div>

                        <?php if (isset($_GET['detailed'])) { ?>
                            <div class="trophy-detail trophy-platinum">
                                <?= (int) $progress['platinum']; ?>
                            </div>
                            <div class="trophy-detail trophy-gold">
                                <?= (int) $progress['gold']; ?>
                            </div>
                            <div class="trophy-detail trophy-silver">
                                <?= (int) $progress['silver']; ?>
                            </div>
                            <div class="trophy-detail trophy-bronze">
                                <?= (int) $progress['bronze']; ?>
                            </div>
                        <?php } ?>
                    </div>
                </div>

                <?php if ($showPlayerStats && !$playerFirst) { ?>
                    <div class="player-stats-row">
                        <span class="trophy-platinum"><?= (int) $progress['player_platinum']; ?></span>
                        <span class="trophy-gold"><?= (int) $progress['player_gold']; ?></span>
                        <span class="trophy-silver"><?= (int) $progress['player_silver']; ?></span>
                        <span class="trophy-bronze"><?= (int) $progress['player_bronze']; ?></span>
                    </div>
                <?php } ?>
            </div>
            <?php
        } elseif ($showHelp) {
            ?>
            <div class="overlay-help">
                <div class="overlay-help-title">PSN100 Stream Overlay</div>

                <p>Add one of the following parameters to the URL to use the overlay:</p>

                <div class="overlay-help-option">
                    <strong>Trophy Target</strong><br>
                    Displays a specific trophy and its description.<br>
                    <a href="?trophy=12345"><code>?trophy=12345</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Player Trophy Stats</strong><br>
                    Displays the player's total platinum, gold, silver and bronze trophy counts.<br>
                    <a href="?player=Ragowit"><code>?player=Ragowit</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Current Game Progress</strong><br>
                    Displays trophy count and Sony's weighted progress for the player's most recently updated
                    game.<br>
                    <a href="?progress=Ragowit"><code>?progress=Ragowit</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Progress + Player Stats</strong><br>
                    Displays game progress with the player's total trophy stats underneath in the same Browser
                    Source.<br>
                    <a href="?progress=Ragowit&amp;stats"><code>?progress=Ragowit&amp;stats</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Player Stats First</strong><br>
                    When using <code>&amp;stats</code>, places the player's total trophy stats above the game
                    progress instead.<br>
                    <a
                        href="?progress=Ragowit&amp;stats&amp;playerfirst"
                    ><code>?progress=Ragowit&amp;stats&amp;playerfirst</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Game Position</strong><br>
                    Selects which game to display from the player's recently updated games. Position 1 is the most
                    recent game, position 2 is the second most recent, and so on. If omitted, position 1 is used.<br>
                    <a href="?progress=Ragowit&amp;position=2"><code>?progress=Ragowit&amp;position=2</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Trophy-based Progress</strong><br>
                    Calculates progress from trophies earned divided by total trophies instead of Sony's weighted
                    progress.<br>
                    <a
                        href="?progress=Ragowit&amp;trophyprogress"
                    ><code>?progress=Ragowit&amp;trophyprogress</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Detailed Game Progress</strong><br>
                    Also displays platinum, gold, silver and bronze counts for the game.<br>
                    <a href="?progress=Ragowit&amp;detailed"><code>?progress=Ragowit&amp;detailed</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Show Game Name</strong><br>
                    Adds the game name above the progress row.<br>
                    <a href="?progress=Ragowit&amp;game"><code>?progress=Ragowit&amp;game</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Combine Options</strong><br>
                    Parameters can be combined as needed.<br>
                    <a
                        href="?progress=Ragowit&amp;position=2&amp;stats&amp;trophyprogress&amp;detailed&amp;game"
                    ><code
                    >?progress=Ragowit&amp;position=2&amp;stats&amp;trophyprogress&amp;detailed&amp;game</code></a>
                </div>

                <div class="overlay-help-option">
                    <strong>Disable Automatic Refresh</strong><br>
                    Player and progress overlays refresh automatically every 60 seconds. Add
                    <code>&amp;norefresh</code> to disable it.<br>
                    <a href="?progress=Ragowit&amp;norefresh"><code>?progress=Ragowit&amp;norefresh</code></a>
                </div>

                <p class="overlay-help-note">
                    Replace <strong>Ragowit</strong> with your PSN Online ID, then add the resulting URL as a Browser
                    Source in OBS. Player and progress overlays automatically request fresh player data on each
                    refresh.
                </p>
            </div>
            <?php
        }
        ?>
    </body>
</html>
