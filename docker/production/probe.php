<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Optional end-to-end queue probe. The worker must share the signing key and cache.
$key = 'ops-probe:'.bin2hex(random_bytes(16));
Queue::push(static function () use ($key): void {
    Cache::put($key, 'done', 60);
});
for ($n = 0; $n < 50; $n++) {
    usleep(500000);
    if (Cache::pull($key) === 'done') {
        echo "Queue round trip succeeded.\n";
        exit(0);
    }
}
fwrite(STDERR, "No queue response within 25 seconds.\n");
exit(1);
