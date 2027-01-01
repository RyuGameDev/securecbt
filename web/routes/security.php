<?php

use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:developer')->prefix('admin/keamanan')->group(function () {
    Route::get('/', [SecurityController::class, 'index'])->name('settings.index');
    Route::post('/', [SecurityController::class, 'save'])->name('settings.save');
});
Route::middleware('can:siswa')->prefix('siswa')->group(function () {
    Route::post('jadwal/{exam}/pindah', [IncidentController::class, 'transfer'])->middleware('throttle:5,1,transfer:')->name('student.transfer');
    Route::post('ujian/{attempt}/kejadian', [IncidentController::class, 'event'])->whereNumber('attempt')->middleware('throttle:64,1,event:')->name('attempt.event');
    Route::post('ujian/{attempt}/buka', [IncidentController::class, 'unlock'])->whereNumber('attempt')->middleware('throttle:5,1,unlock:')->name('attempt.unlock');
});
Route::get('pengawasan/{exam}/percobaan/{attempt}', [InterventionController::class, 'show'])->whereNumber('attempt')->name('monitor.attempt');
Route::post('pengawasan/{exam}/percobaan/{attempt}', [InterventionController::class, 'act'])->whereNumber('attempt')->middleware('throttle:35,1,action:')->name('monitor.act');
