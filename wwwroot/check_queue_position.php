<?php

declare(strict_types=1);

use PSN100\JsonResponseEmitter;
use PSN100\Queue\PlayerQueueController;

require_once __DIR__ . '/init.php';

$reply = new PlayerQueueController($database)->follow($_GET, $_SERVER);
new JsonResponseEmitter()->respond($reply, $reply->httpStatus);
