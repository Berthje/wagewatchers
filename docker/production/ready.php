<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

try {
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (! $app->isProduction() || ! $app->configurationIsCached() || config('app.debug')
        || ! DB::table('publication_state')->where('id', 1)->exists()) {
        exit(1);
    }
    foreach (['default', 'cache'] as $connection) {
        Redis::connection($connection)->ping();
    }
} catch (Throwable) {
    exit(1);
}
