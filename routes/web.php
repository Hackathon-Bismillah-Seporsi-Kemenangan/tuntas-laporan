<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\LaporanController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/laporan');
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::patch('/laporan/{post}/status', [LaporanController::class, 'updateStatus'])->name('laporan.status');
    Route::get('/laporan/{post}/sumber', [LaporanController::class, 'source'])->name('laporan.source');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
