<?php

declare(strict_types=1);

// PSR-4 autoloader for the PSN100\ namespace, mapped to wwwroot/classes/.
// Classes that are not namespaced yet are still loaded with require_once.
spl_autoload_register(static function (string $class): void {
    $prefix = 'PSN100\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $path = __DIR__ . '/classes/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($path)) {
        require $path;
    }
});
