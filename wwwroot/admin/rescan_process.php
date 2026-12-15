<?php

declare(strict_types=1);

use PSN100\Admin\GameRescanProcessor;

require_once '../vendor/autoload.php';
require_once __DIR__ . '/bootstrap.php';
require_once '../classes/Admin/GameRescanProcessor.php';

$processor = GameRescanProcessor::fromDatabase($database);
$processor->processRequest($_POST ?? [], $_SERVER ?? []);
