<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CitizenReportController;
use App\Http\Controllers\CitizenReviewController;
use App\Http\Controllers\IsuController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PetaController;
use App\Http\Controllers\RefreshController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RingkasanController;
use Illuminate\Support\Facades\Route;

// One URL for citizens: the complaint form lives on the home page.
Route::get('/', [CitizenReportController::class, 'create'])->name('aduan.create');

// Old /aduan links keep working, but only GET may redirect: POST /aduan still submits the form.
Route::get('/aduan', fn () => redirect('/'));
Route::post('/aduan', [CitizenReportController::class, 'store'])->middleware('throttle:8,1')->name('aduan.store');
// Voice to text for the description field; each call costs server CPU, so it is throttled.
Route::post('/aduan/suara', [CitizenReportController::class, 'transcribe'])->middleware('throttle:10,1')->name('aduan.transcribe');
Route::get('/aduan/diterima', [CitizenReportController::class, 'receipt'])->name('aduan.receipt');
Route::get('/aduan/lacak', [CitizenReportController::class, 'track'])->name('aduan.track');
Route::post('/aduan/lacak', [CitizenReportController::class, 'track'])->middleware('throttle:20,1');
// Signed URL: only the browser that entered the right tracking code can stream the video.
Route::get('/aduan/{report}/video', [CitizenReportController::class, 'video'])->middleware('signed')->name('aduan.video');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/ringkasan', [RingkasanController::class, 'index'])->name('ringkasan.index');
    Route::get('/peta', [PetaController::class, 'index'])->name('peta.index');
    Route::get('/isu', [IsuController::class, 'index'])->name('isu.index');
    Route::get('/tinjauan', [ReviewController::class, 'index'])->name('review.index');
    Route::get('/tinjauan/aduan', [CitizenReviewController::class, 'index'])->name('aduan.review');
    Route::patch('/tinjauan/aduan/{report}', [CitizenReviewController::class, 'update'])->name('aduan.update');
    Route::get('/tinjauan/aduan/{report}/foto', [CitizenReviewController::class, 'photo'])->name('aduan.photo');
    Route::get('/tinjauan/aduan/{report}/video', [CitizenReviewController::class, 'video'])->name('aduan.video.staff');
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
