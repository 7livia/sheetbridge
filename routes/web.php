<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;   // ← new
use App\Http\Controllers\SheetSourceController;
use App\Http\Controllers\SheetTabController;    // ← new
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');   // ← was a redirect

    Route::resource('sources', SheetSourceController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);       // ← added show, update

    Route::post('/sources/{source}/tabs', [SheetTabController::class, 'store'])->name('tabs.store');   // ← new
    Route::patch('/tabs/{tab}', [SheetTabController::class, 'update'])->name('tabs.update');           // ← new
    Route::delete('/tabs/{tab}', [SheetTabController::class, 'destroy'])->name('tabs.destroy');        // ← new

    Route::post('/sources/{source}/sync', [SyncController::class, 'source'])->name('sources.sync');
    Route::post('/sync', [SyncController::class, 'all'])->name('sync.all');
});