<?php

declare(strict_types=1);

use App\Domain\Feedback\FeedbackController;
use App\Domain\Ownership\DraftController;
use App\Domain\Ownership\EntryController;
use App\Domain\Ownership\PairingController;
use App\Domain\Ownership\PrivateRequest;
use App\Domain\Ownership\SessionController;
use App\Domain\Posts\OwnerPostController;
use Illuminate\Support\Facades\Route;

Route::middleware(PrivateRequest::class)->group(function () {
    Route::get('session', [SessionController::class, 'start'])->block();
    Route::post('restore', [SessionController::class, 'restore'])->block();
    Route::post('lock', [SessionController::class, 'lock'])->block();

    Route::post('preview', [EntryController::class, 'preview'])->block();
    Route::get('entries', [EntryController::class, 'index'])->block();
    Route::post('entries', [EntryController::class, 'store'])->block();
    Route::prefix('entries/{series}')->group(function () {
        Route::get('post', [OwnerPostController::class, 'status'])->block();
        Route::post('post/preview', [OwnerPostController::class, 'preview'])->block();
        Route::post('post', [OwnerPostController::class, 'publish'])->block();
        Route::post('post/withdraw', [OwnerPostController::class, 'withdraw'])->block();
        Route::post('ack', [EntryController::class, 'acknowledge'])->block();
        Route::post('periods', [EntryController::class, 'append'])->block();
        Route::post('remember', [SessionController::class, 'remember'])->block();
        Route::post('revoke', [SessionController::class, 'revoke'])->block();
        Route::post('rotate', [SessionController::class, 'rotate'])->block();
        Route::patch('{observation}', [EntryController::class, 'correct'])->block();
        Route::delete('{observation}', [EntryController::class, 'deletePeriod'])->block();
        Route::delete('/', [EntryController::class, 'deleteSeries'])->block();
    });

    Route::put('draft', [DraftController::class, 'store'])->block();
    Route::get('draft', [DraftController::class, 'show'])->block();
    Route::delete('draft', [DraftController::class, 'discard'])->block();

    Route::post('pairings', [PairingController::class, 'start'])->block();
    Route::post('pairings/match', [PairingController::class, 'match'])->block();
    Route::post('pairings/approve', [PairingController::class, 'approve'])->block();
    Route::post('pairings/status', [PairingController::class, 'status'])->block();
    Route::post('pairings/redeem', [PairingController::class, 'redeem'])->block();
    Route::delete('pairings', [PairingController::class, 'cancel'])->block();

    Route::post('feedback', [FeedbackController::class, 'store'])->block();
    Route::post('feedback/status', [FeedbackController::class, 'status'])->block();
});
