<?php

declare(strict_types=1);

// PSR-4 autoloader for the PSN100\ namespace, mapped to wwwroot/classes/.
// Classes in the root of wwwroot/classes/ are not namespaced yet; they are
// loaded from wwwroot/classes/<ClassName>.php so that a class never depends on
// another file having required it first.
spl_autoload_register(static function (string $class): void {
    $prefix = 'PSN100\\';

    if (str_starts_with($class, $prefix)) {
        $relativeClass = substr($class, strlen($prefix));
        $path = __DIR__ . '/classes/' . str_replace('\\', '/', $relativeClass) . '.php';
    } elseif (!str_contains($class, '\\')) {
        $path = __DIR__ . '/classes/' . $class . '.php';
    } else {
        return;
    }

    if (is_file($path)) {
        require_once $path;
    }
});
