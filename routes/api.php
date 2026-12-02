<?php

// Add these lines to your routes/api.php (or routes/web.php if you're not using
// a separate API guard yet).

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

Route::prefix('documents')->group(function () {
    Route::get('/', [DocumentController::class, 'index']);
    Route::post('/', [DocumentController::class, 'store']);
    Route::get('/{document}', [DocumentController::class, 'show']);
    Route::post('/{document}/reingest', [DocumentController::class, 'reingest']);
    Route::delete('/{document}', [DocumentController::class, 'destroy']);


});

Route::prefix('chat')->group(function () {
    Route::post('/ask', [ChatController::class, 'ask']);
    Route::get('/sessions', [ChatController::class, 'sessions']);
    Route::get('/sessions/{chatSession}', [ChatController::class, 'history']);
    Route::post('/messages/{chatMessage}/feedback', [ChatController::class, 'feedback']);
});
