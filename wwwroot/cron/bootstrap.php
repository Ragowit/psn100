<?php

declare(strict_types=1);

// nginx doesn't let anyone reach these scripts, but PHP's built-in server would run them.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

require_once dirname(__DIR__) . '/autoload.php';
