<?php

declare(strict_types=1);

use PSN100\NavigationBarRenderer;
use PSN100\NavigationState;

$navigationState = NavigationState::fromGlobals($_SERVER ?? [], $_GET ?? []);
$navigationBarRenderer = NavigationBarRenderer::create($navigationState);

echo $navigationBarRenderer->render();
