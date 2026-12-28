<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            'locale' => app()->getLocale(),
            'preview' => (bool) config('app.preview'),
            'currentMonth' => now('Europe/Brussels')->format('Y-m'),
        ];
    }
}
