<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;   
use App\Http\Controllers\SheetSourceController;
use App\Http\Controllers\SheetTabController;    
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MappingController;
use App\Http\Controllers\PreviewController;
use App\Http\Controllers\SyncRunController;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');   

    Route::resource('sources', SheetSourceController::class)
        ->only(['index', 'store', 'show', 'update', 'destroy']);       

    Route::post('/sources/{source}/tabs', [SheetTabController::class, 'store'])->name('tabs.store');  
    Route::patch('/tabs/{tab}', [SheetTabController::class, 'update'])->name('tabs.update');           
    Route::delete('/tabs/{tab}', [SheetTabController::class, 'destroy'])->name('tabs.destroy');  
    
    Route::get('/preview', [PreviewController::class, 'index'])->name('preview');
    Route::get('/preview/data', [PreviewController::class, 'data'])->name('preview.data');

    Route::get('/tabs/{tab}/mappings', [MappingController::class, 'edit'])->name('mappings.edit');
    Route::post('/tabs/{tab}/mappings', [MappingController::class, 'store'])->name('mappings.store');
    Route::put('/mappings/{mapping}', [MappingController::class, 'update'])->name('mappings.update');
    Route::delete('/mappings/{mapping}', [MappingController::class, 'destroy'])->name('mappings.destroy');

    Route::post('/sources/{source}/sync', [SyncController::class, 'source'])->name('sources.sync');
    Route::post('/sync', [SyncController::class, 'all'])->name('sync.all');
    
    Route::get('/runs', [SyncRunController::class, 'index'])->name('runs.index');
});