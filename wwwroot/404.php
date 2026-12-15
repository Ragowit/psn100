<?php

declare(strict_types=1);

use PSN100\Html;
use PSN100\NotFoundPage;

require_once __DIR__ . '/autoload.php';

$notFoundPage = NotFoundPage::createDefault();

$title = $notFoundPage->getTitle();
require_once __DIR__ . '/header.php';
?>

<main class="container">
    <div class="row">
        <div class="col-12">
            <h1><?= Html::escape($notFoundPage->getHeading()); ?></h1>
        </div>

        <div class="col-12">
            <p><?= Html::escape($notFoundPage->getMessage()); ?></p>
        </div>
    </div>
</main>

<?php
require_once __DIR__ . '/footer.php';
?>
