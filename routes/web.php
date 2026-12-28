<?php

use App\Domain\Ownership\PrivateRequest;
use App\Http\Controllers\EditionCardController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\PrismController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Language;
use Illuminate\Support\Facades\Route;

Route::prefix('api')->group(base_path('routes/private.php'));
Route::get('api/vocabulary', [PrismController::class, 'vocabulary']);
Route::post('api/preferences', [LanguageController::class, 'preferences'])->middleware(PrivateRequest::class);
Route::post('api/peers', [PrismController::class, 'peers'])->middleware([PrivateRequest::class, 'throttle:90,1']);

Route::get('/', [LanguageController::class, 'choose']);
Route::get('{locale}', [LanguageController::class, 'choose'])->whereIn('locale', Language::SUPPORTED);
Route::get('{locale}/wrapped/{year}/card.png', EditionCardController::class)
    ->whereIn('locale', Language::SUPPORTED)->where('year', '20\d\d');
Route::get('wrapped/{year}', [LanguageController::class, 'choose'])->where('year', '20\d\d');
Route::get('{section}', [LanguageController::class, 'choose'])->whereIn('section', ['explore', 'share', 'compare', 'donate', 'method', 'feedback']);

Route::middleware(HandleInertiaRequests::class)->group(function () {
    Route::get('manage', [PrismController::class, 'information']);
    Route::prefix('{locale}')->whereIn('locale', Language::SUPPORTED)->group(function () {
        Route::get('explore', [PrismController::class, 'explore']);
        Route::get('compare', [PrismController::class, 'share']);
        Route::get('share', [PrismController::class, 'share']);
        Route::get('wrapped/{year}', [PrismController::class, 'wrapped'])->where('year', '20\d\d');
        Route::get('{section}', [PrismController::class, 'information'])->whereIn('section', ['manage', 'method', 'feedback', 'donate']);
    });
});
