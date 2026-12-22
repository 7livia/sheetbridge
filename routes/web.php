<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\SheetSourceController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', fn () => redirect()->route('sources.index'));

    Route::resource('sources', SheetSourceController::class)->only(['index', 'store', 'destroy']);

    Route::post('/sources/{source}/sync', [SyncController::class, 'source'])->name('sources.sync');
    Route::post('/sync', [SyncController::class, 'all'])->name('sync.all');
});