<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\IsuController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PetaController;
use App\Http\Controllers\RefreshController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RingkasanController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/ringkasan');
    Route::get('/ringkasan', [RingkasanController::class, 'index'])->name('ringkasan.index');
    Route::get('/peta', [PetaController::class, 'index'])->name('peta.index');
    Route::get('/isu', [IsuController::class, 'index'])->name('isu.index');
    Route::get('/tinjauan', [ReviewController::class, 'index'])->name('review.index');
    Route::patch('/tinjauan/{post}', [ReviewController::class, 'update'])->name('review.update');
    Route::get('/tinjauan/{post}/sumber', [ReviewController::class, 'source'])->name('review.source');
    Route::patch('/tinjauan/{post}/buka-ulang', [ReviewController::class, 'reopen'])->name('review.reopen');
    Route::post('/isu/{issue}/catatan', [IsuController::class, 'storeNote'])->name('isu.notes.store');
    Route::get('/laporan', [LaporanController::class, 'index'])->name('laporan.index');
    Route::patch('/laporan/{post}/status', [LaporanController::class, 'updateStatus'])->name('laporan.status');
    Route::get('/laporan/{post}/sumber', [LaporanController::class, 'source'])->name('laporan.source');
    Route::post('/perbarui', [RefreshController::class, 'store'])->middleware('throttle:6,1')->name('refresh.store');
    Route::get('/perbarui', [RefreshController::class, 'show'])->name('refresh.show');
    Route::delete('/perbarui', [RefreshController::class, 'destroy'])->name('refresh.destroy');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
