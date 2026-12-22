<?php

declare(strict_types=1);

/*
 * Stand-ins for the Composer packages, which are not installed when the tests run.
 * The client answers every get() with the closure in $onGet.
 */
if (!class_exists('Tustin\\PlayStation\\Client')) {
    eval(<<<'PHP'
        namespace Tustin\PlayStation;

        final class Client
        {
            public ?\Closure $onGet = null;

            public function get(string $path = '', array $query = [], array $headers = []): mixed
            {
                return ($this->onGet)($path, $query, $headers);
            }
        }
        PHP);
}

if (!class_exists('Tustin\\Haste\\Exception\\UnauthorizedHttpException')) {
    eval('namespace Tustin\\Haste\\Exception; class UnauthorizedHttpException extends \RuntimeException {}');
}

if (!class_exists('GuzzleHttp\\Exception\\TransferException')) {
    eval('namespace GuzzleHttp\\Exception; class TransferException extends \RuntimeException {}');
}
