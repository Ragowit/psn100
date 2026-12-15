<?php

declare(strict_types=1);

use PSN100\PlayerNavigation;
use PSN100\PlayerNavigationRenderer;

if (!isset($playerNavigation) || !$playerNavigation instanceof PlayerNavigation) {
    throw new RuntimeException('Player navigation data is missing.');
}

$renderer = new PlayerNavigationRenderer();

echo $renderer->render($playerNavigation);
