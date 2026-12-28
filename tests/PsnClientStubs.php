<?php

declare(strict_types=1);

/*
 * Stand-ins for the Composer packages, which are not installed when the tests run.
 */
if (!class_exists('Tustin\\PlayStation\\Client')) {
    eval('namespace Tustin\\PlayStation; final class Client {}');
}

if (!class_exists('Tustin\\Haste\\Exception\\UnauthorizedHttpException')) {
    eval('namespace Tustin\\Haste\\Exception; class UnauthorizedHttpException extends \RuntimeException {}');
}

if (!class_exists('Tustin\\Haste\\Exception\\NotFoundHttpException')) {
    eval('namespace Tustin\\Haste\\Exception; class NotFoundHttpException extends \RuntimeException {}');
}

if (!class_exists('GuzzleHttp\\Exception\\TransferException')) {
    eval('namespace GuzzleHttp\\Exception; class TransferException extends \RuntimeException {}');
}
