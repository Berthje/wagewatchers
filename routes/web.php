<?php

use App\Domain\Ownership\PrivateRequest;
use App\Http\Controllers\LanguageController;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::prefix('api')->group(base_path('routes/private.php'));
Route::post('api/preferences', [LanguageController::class, 'preferences'])->middleware(PrivateRequest::class);

Route::get('/', [LanguageController::class, 'choose']);
Route::get('wrapped/{year}', [LanguageController::class, 'choose'])->where('year', '20\d\d');
Route::get('{section}', [LanguageController::class, 'choose'])->whereIn('section', ['explore', 'share', 'compare', 'donate', 'method', 'feedback']);
Route::middleware(HandleInertiaRequests::class)->get('/{locale}/explore', fn () => Inertia::render('Explore'))->whereIn('locale', ['en', 'fr', 'nl', 'de']);
