<?php

declare(strict_types=1);

use PSN100\IpAddressResolver;
use PSN100\IpRateLimitBucket;
use PSN100\IpRateLimitService;
use PSN100\ScanLog\ScanLog;

require_once __DIR__ . '/init.php';

$ipAddress = IpAddressResolver::resolveFromServer($_SERVER);

if (!new IpRateLimitService($database)->checkAndRecord($ipAddress, IpRateLimitBucket::ScanLogPoll)) {
    http_response_code(429);
    exit;
}

$scanLog = new ScanLog($database);
require __DIR__ . '/scan_log.php';
