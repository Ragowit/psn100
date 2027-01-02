<?php

declare(strict_types=1);

use PSN100\Changelog\Changelog;
use PSN100\Html;
use PSN100\RequestParameter;
use PSN100\StaticAsset;

$changelog = new Changelog($database);
$paginator = $changelog->paginate(RequestParameter::toPage($_GET['page'] ?? null));
$date = null;

$title = "Changelog ~ PSN 100%";
require_once("header.php");
?>

<main class="container">
    <div class="row">
        <div class="col-12">
            <h1>Changelog</h1>
        </div>
    </div>

    <div class="bg-body-tertiary p-3 rounded">
        <div class="row" id="changelog">
            <?php foreach ($changelog->getEntries($paginator) as $entry) { ?>
                <?php
                if ($entry->time->format('Y-m-d') !== $date) {
                    $date = $entry->time->format('Y-m-d');
                    echo "<h2 class=\"col-12\">{$date}</h2>";
                }
                ?>
                <time class="col-4 col-sm-2 col-md-1 text-nowrap small text-body-secondary"
                    datetime="<?= $entry->time->format(DATE_ATOM); ?>"><?= $entry->time->format('H:i:s'); ?></time>
                <div class="col-8 col-sm-10 col-md-11"><?= $entry->render(); ?></div>
            <?php } ?>
        </div>
    </div>

    <?= $paginationRenderer->renderListFooter($paginator, [], 'Changelog page navigation'); ?>

    <script src="<?= Html::escape(StaticAsset::url('/js/changelog.js')); ?>" defer></script>
</main>

<?php
require_once("footer.php");
?>
