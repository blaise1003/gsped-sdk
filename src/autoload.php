<?php

declare(strict_types=1);

spl_autoload_register(function ($class) {
    $prefix = 'Gsped\\';
    $baseDir = __DIR__ . '/Gsped/';

    $length = strlen($prefix);
    if (strncmp($class, $prefix, $length) !== 0) {
        return;
    }

    $relativeClass = substr($class, $length);
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});
