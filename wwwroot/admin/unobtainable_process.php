<?php

declare(strict_types=1);

use PSN100\Admin\AdminRequest;
use PSN100\Admin\AdminTaskResult;
use PSN100\Admin\AdminTaskStream;
use PSN100\Admin\TrophyStatusRequestHandler;

require_once __DIR__ . '/bootstrap.php';

$request = AdminRequest::fromGlobals($_SERVER, $_POST);
AdminTaskStream::toBrowser()->run(
    static fn (AdminTaskStream $stream): AdminTaskResult => TrophyStatusRequestHandler::fromDatabase($database)
        ->handle($request, $stream)
);
