<?php

declare(strict_types=1);

// PSR-4 autoloader: PSN100\Foo\Bar is loaded from wwwroot/classes/Foo/Bar.php.
spl_autoload_register(static function (string $class): void {
    $prefix = 'PSN100\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $path = __DIR__ . '/classes/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});
