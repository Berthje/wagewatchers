<?php

use App\Domain\Ownership\PrivateRequest;
use App\Domain\Posts\PostController;
use App\Http\Controllers\EditionCardController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\PrismController;
use App\Http\Middleware\CurrentEdition;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Language;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(base_path('routes/private.php'));
Route::get('api/posts', [PostController::class, 'index']);
Route::get('api/posts/{slug}', [PostController::class, 'show']);
Route::get('api/explore/options', [PrismController::class, 'options']);
Route::get('api/vocabulary', [PrismController::class, 'vocabulary']);
Route::get('api/vocabulary/{locale}/{part}', [PrismController::class, 'directory'])
    ->whereIn('locale', Language::SUPPORTED)->where('part', 'jobs|(?:terms-)?[A-Z]{2}');
Route::post('api/preferences', [LanguageController::class, 'preferences'])->middleware(PrivateRequest::class);
Route::post('api/peers', [PrismController::class, 'peers'])->middleware([PrivateRequest::class, 'throttle:90,1']);

Route::get('/', [LanguageController::class, 'choose']);
Route::get('{locale}', [LanguageController::class, 'choose'])->whereIn('locale', Language::SUPPORTED);
Route::middleware(CurrentEdition::class)->where(['year' => '20\d\d'])->group(function () {
    Route::get('wrapped/{year}', [LanguageController::class, 'choose']);
    Route::prefix('{locale}/wrapped/{year}')->whereIn('locale', Language::SUPPORTED)->group(function () {
        Route::get('card.png', EditionCardController::class);
        Route::get('/', [PrismController::class, 'wrapped'])->middleware(HandleInertiaRequests::class);
    });
});
Route::get('{section}', [LanguageController::class, 'choose'])->whereIn('section', ['explore', 'share', 'compare', 'donate', 'method', 'feedback', 'posts']);

Route::middleware(HandleInertiaRequests::class)->group(function () {
    Route::get('manage', [PrismController::class, 'information']);
    Route::prefix('{locale}')->whereIn('locale', Language::SUPPORTED)->group(function () {
        Route::get('explore', [PrismController::class, 'explore']);
        Route::get('posts', [PrismController::class, 'posts']);
        Route::get('posts/{slug}', [PrismController::class, 'post'])->where('slug', '[a-f0-9]{32}');
        Route::get('compare', [PrismController::class, 'share']);
        Route::get('share', [PrismController::class, 'share']);
        Route::get('{section}', [PrismController::class, 'information'])->whereIn('section', ['manage', 'method', 'feedback', 'donate']);
    });
});
