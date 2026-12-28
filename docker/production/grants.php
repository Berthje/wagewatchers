<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (DB::selectOne('SELECT current_user AS role')->role !== 'ww_owner') {
    exit(1);
}
DB::unprepared(file_get_contents(__DIR__.'/privileges.sql'));
