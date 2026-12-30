<?php

declare(strict_types=1);

defined('ABSPATH') || exit;

// No Composer on most WordPress sites: the plugin loads its own classes.
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'Ruvelo\\WP\\Errors\\', 17) !== 0) {
        return;
    }

    $file = __DIR__.'/'.str_replace('\\', '/', substr($class, 17)).'.php';

    if (is_file($file)) {
        require $file;
    }
});
