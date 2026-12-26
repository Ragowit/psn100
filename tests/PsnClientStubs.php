<?php

declare(strict_types=1);

/*
 * Stand-ins for the Composer packages, which are not installed when the tests run.
 * The client answers every get() with the closure in $onGet, and users()->find() with $onFindUser.
 */
if (!class_exists('Tustin\\PlayStation\\Client')) {
    eval(<<<'PHP'
        namespace Tustin\PlayStation;

        final class Client
        {
            public ?\Closure $onGet = null;
            public ?\Closure $onFindUser = null;

            public function get(string $path = '', array $query = [], array $headers = []): mixed
            {
                return ($this->onGet)($path, $query, $headers);
            }

            public function users(): object
            {
                return new class ($this->onFindUser) {
                    public function __construct(private ?\Closure $onFindUser)
                    {
                    }

                    public function find(string $accountId): object
                    {
                        return ($this->onFindUser)($accountId);
                    }
                };
            }
        }
        PHP);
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
