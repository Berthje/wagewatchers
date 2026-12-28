<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(HandleInertiaRequests::class)->get('/', fn () => Inertia::render('Explore'));
