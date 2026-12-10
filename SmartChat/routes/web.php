<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserSearchController;
use Illuminate\Support\Facades\Route;

// Public landing page
Route::view('/', 'welcome')->name('home');

Route::middleware('auth')->group(function () {
    // Pages
    Route::get('/chat', [ChatController::class, 'index'])->name('dashboard');
    Route::get('/chat/{conversation}', [ChatController::class, 'show'])->name('chat.show');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('settings.update');

    // Private files (checked against conversation membership)
    Route::get('/attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show');

    // AJAX endpoints used by resources/js/chat/*.js (session + CSRF protected)
    Route::prefix('ajax')->name('ajax.')->group(function () {
        Route::get('/users', UserSearchController::class)->name('users.search');

        Route::get('/conversations', [ChatController::class, 'conversations'])->name('conversations.index');
        Route::post('/conversations', [ChatController::class, 'start'])->name('conversations.start');
        Route::get('/conversations/{conversation}', [ChatController::class, 'details'])->name('conversations.show');
        Route::get('/conversations/{conversation}/shared', [ChatController::class, 'shared'])->name('conversations.shared');

        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index'])->name('messages.index');
        Route::get('/conversations/{conversation}/sync', [MessageController::class, 'sync'])->name('messages.sync');
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])
            ->middleware('throttle:60,1')->name('messages.store');
        Route::post('/conversations/{conversation}/read', [MessageController::class, 'markRead'])->name('messages.read');
        Route::get('/conversations/{conversation}/search', [MessageController::class, 'search'])->name('messages.search');

        Route::patch('/messages/{message}', [MessageController::class, 'update'])->name('messages.update');
        Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
        Route::post('/messages/{message}/reactions', [MessageController::class, 'react'])->name('messages.react');
        Route::post('/messages/{message}/forward', [MessageController::class, 'forward'])->name('messages.forward');

        Route::post('/calls', [CallController::class, 'start'])->name('calls.start');
        Route::post('/calls/{call}/accept', [CallController::class, 'accept'])->name('calls.accept');
        Route::post('/calls/{call}/reject', [CallController::class, 'reject'])->name('calls.reject');
        Route::post('/calls/{call}/end', [CallController::class, 'end'])->name('calls.end');
        Route::post('/calls/{call}/signal', [CallController::class, 'signal'])
            ->middleware('throttle:600,1')->name('calls.signal');
    });
});

require __DIR__.'/auth.php';
