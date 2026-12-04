#!/usr/bin/env php
<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;

$basePath = getenv('APP_BASE_PATH') ?: getcwd();

if (! is_string($basePath) || ! is_file($basePath.'/bootstrap/app.php')) {
    $basePath = '/var/www/html';
}

try {
    require $basePath.'/vendor/autoload.php';

    $application = require $basePath.'/bootstrap/app.php';
    $application->make(Kernel::class)->bootstrap();

    $connection = $application->make('db')->connection();
    $connection->getPdo();
    $connection->select('select 1');

    exit(0);
} catch (Throwable) {
    // The entrypoint owns the retry policy and intentionally avoids logging a
    // driver exception here because it may contain connection configuration.
    exit(1);
}
