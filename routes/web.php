<?php

use App\Http\Controllers\GoogleDriveOAuthController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', fn (): RedirectResponse => redirect('/admin'));

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/admin/google-drive/connect', [GoogleDriveOAuthController::class, 'redirect'])
        ->name('google-drive.connect');
    Route::get('/admin/google-drive/callback', [GoogleDriveOAuthController::class, 'callback'])
        ->name('google-drive.callback');
});
