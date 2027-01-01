<?php

use App\Http\Controllers\AndroidController;
use App\Http\Controllers\SebController;
use App\Http\Controllers\SebProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:siswa')->prefix('siswa/jadwal/{exam}/android')->name('android.')->group(function () {
    Route::post('tantangan', [AndroidController::class, 'challenge'])->middleware('throttle:6,1,android_ch:')->name('challenge');
    Route::post('verifikasi', [AndroidController::class, 'verify'])->middleware('throttle:6,1,android_v:')->name('verify');
    Route::post('status', [AndroidController::class, 'status'])->middleware('throttle:30,1,android_s:')->name('status');
});
Route::post('pengawasan/{exam}/perangkat', [AndroidController::class, 'approve'])->middleware('throttle:30,1,approve:')->name('monitor.approve');

Route::middleware('can:siswa')->prefix('siswa/jadwal/{exam}/seb')->group(function () {
    Route::post('cek', [SebController::class, 'challenge'])->middleware('throttle:10,1,sebch:')->name('seb.challenge');
    Route::post('{page}', [SebController::class, 'verify'])->whereUuid('page')->middleware('throttle:10,1,sebver:')->name('seb.verify');
});
Route::middleware('can:developer')->prefix('admin/aplikasi')->name('distribution.')->group(function () {
    Route::get('/', [SebProfileController::class, 'index'])->name('index');
    Route::post('seb', [SebProfileController::class, 'create'])->middleware('throttle:12,1,sebup:')->name('seb');
    Route::post('seb/{profile}', [SebProfileController::class, 'change'])->name('seb.change');
});
