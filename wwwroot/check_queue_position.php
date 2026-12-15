<?php

declare(strict_types=1);

use PSN100\PlayerQueueEndpoint;

require_once 'init.php';

$endpoint = PlayerQueueEndpoint::fromDatabase($database);
$endpoint->handleQueuePosition($_GET ?? [], $_SERVER ?? []);
