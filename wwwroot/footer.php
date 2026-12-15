<?php

declare(strict_types=1);

use PSN100\BootstrapAssets;
use PSN100\FooterRenderer;
use PSN100\FooterViewModel;
use PSN100\Html;

$footerViewModel = FooterViewModel::createDefault();
$footerRenderer = new FooterRenderer();

echo $footerRenderer->render($footerViewModel);
?>
        
        <!-- Popper.js, then Bootstrap JS -->
        <script src="<?= Html::escape(BootstrapAssets::popperScriptUrl()); ?>"></script>
        <script src="<?= Html::escape(BootstrapAssets::scriptUrl()); ?>"></script>
    </body>
</html>
