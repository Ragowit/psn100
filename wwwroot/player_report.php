<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\Html;
use PSN100\IpRateLimitService;
use PSN100\Player;
use PSN100\PlayerPage;
use PSN100\PlayerReportHandler;
use PSN100\PlayerReportRequest;
use PSN100\PlayerReportService;
use PSN100\PlayerSummaryService;

/**
 * The form to report a player with, and what became of the report.
 *
 * @var PDO $database
 * @var Player $player
 * @var PlayerPage $playerPage
 */

$request = PlayerReportRequest::fromArrays($_POST, $_SERVER);
$reportResult = new PlayerReportHandler(new PlayerReportService($database), new IpRateLimitService($database))
    ->handleReportRequest($player->accountId, $request);
$playerSummary = new PlayerSummaryService($database)->getSummary($player);

$title = "{$player->onlineId}'s Report ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <?php require_once("player_header.php"); ?>

    <div class="p-3">
        <div class="row">
            <?php require __DIR__ . '/player_menu.php'; ?>
        </div>
    </div>

    <div class="row">
        <?php
        if ($reportResult->hasMessage()) {
            $alertClass = $reportResult->isSuccess() ? 'success' : 'warning';
            ?>
            <div class="col-12 mb-3">
                <div class="alert alert-<?= $alertClass; ?>" role="alert">
                    <?= $reportResult->getEscapedMessage(); ?>
                </div>
            </div>
            <?php
        }
        ?>

        <div class="col-12 mb-3">
            <div class="bg-body-tertiary p-3 rounded">
                <form method="post">
                    <?= CsrfTokenManager::hiddenField('public'); ?>
                    <div class="mb-3">
                        <label for="explanation" class="form-label">What's wrong?</label>
                        <ul>
                            <li>Only report issues with trophies. If the player have done something outside of
                                PlayStation trophies, it's not going to be handled.</li>
                            <li>Include the game and trophy name and why it's wrong.</li>
                            <li>"This player is banned on X and/or Y!" isn't going to help, we need specific details on
                                what trophy and why it's wrong.</li>
                        </ul>
                        <textarea class="form-control" id="explanation" name="explanation" rows="7"
                            maxlength="<?= PlayerReportService::MAX_EXPLANATION_LENGTH; ?>"
                            aria-describedby="explanationHelp"><?=
                                Html::escape($request->getExplanation());
                            ?></textarea>
                        <div id="explanationHelp" class="form-text">Or use <a class="link-underline
                            link-underline-opacity-0 link-underline-opacity-100-hover"
                            href="https://github.com/Ragowit/psn100/issues">issues</a> to include images and get
                            feedback on your report (requires GitHub login).</div>
                    </div>
                    <button type="submit" class="btn btn-primary">Submit</button>
                </form>
            </div>
        </div>
    </div>
</main>

<?php
require_once("footer.php");
?>
