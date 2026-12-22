<?php

declare(strict_types=1);

use PSN100\Admin\TrophyMergeProcessor;
use PSN100\SessionManager;

require_once __DIR__ . '/bootstrap.php';

// The work can take minutes; do not block the admin's other requests meanwhile.
SessionManager::release();

$processor = TrophyMergeProcessor::fromDatabase($database);
$processor->processRequest($_POST ?? [], $_SERVER ?? []);
