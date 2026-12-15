<?php

declare(strict_types=1);

use PSN100\CsrfTokenManager;
use PSN100\HttpMethod;
use PSN100\JsonResponseEmitter;
use PSN100\PlayerQueueEndpoint;
use PSN100\PlayerQueueResponse;
use PSN100\SessionManager;

require_once 'init.php';

$jsonResponder = new JsonResponseEmitter();

if (!HttpMethod::fromServer($_SERVER)->isPost()) {
    $jsonResponder->respond(
        PlayerQueueResponse::error('Queue submissions must use POST.')->toArray(),
        405
    );
    exit;
}

SessionManager::ensureStarted();

$submittedToken = $_POST['_csrf_token'] ?? '';
if (!CsrfTokenManager::validate('public', $submittedToken)) {
    $jsonResponder->respond(
        PlayerQueueResponse::error('Your session has expired. Please reload the page and try again.')->toArray(),
        403
    );
    exit;
}

$endpoint = PlayerQueueEndpoint::fromDatabase($database);
$endpoint->handleAddToQueue($_POST ?? [], $_SERVER ?? []);
