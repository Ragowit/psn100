<?php

declare(strict_types=1);

use PSN100\RarityScale;
use PSN100\RequestParameter;
use PSN100\TrophyListPage;
use PSN100\TrophyListService;

$trophyListPage = new TrophyListPage(
    new TrophyListService($database),
    RequestParameter::toPage($_GET['page'] ?? null)
);
$trophies = $trophyListPage->getTrophies();
$playerOnlineId = null;
$rarityScales = RarityScale::cases();
$playerStatusNotice = null;

$title = "Trophies ~ PSN 100%";
require_once('header.php');
?>

<main class="container">
    <div class="row">
        <div class="col-12">
            <h1>Trophies</h1>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded mt-3">
        <div class="row">
            <div class="col-12">
                <?php require __DIR__ . '/trophy_table.php'; ?>
            </div>
        </div>
    </div>

    <div class="mt-3">
        <?= $paginationRenderer->renderListFooter($trophyListPage->getPaginator(), [], 'Trophies page navigation'); ?>
    </div>
</main>

<?php
require_once('footer.php');
?>
