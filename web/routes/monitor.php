<?php

use App\Http\Controllers\MonitorController;
use Illuminate\Support\Facades\Route;

Route::prefix('pengawasan')->name('monitor.')->controller(MonitorController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{exam}', 'show')->whereNumber('exam')->middleware('throttle:100,1,mon:')->name('show');
    Route::post('{exam}/hadir/{participant}', 'attendance')->whereNumber('participant')->name('attendance');
    Route::post('{exam}/catatan', 'note')->middleware('throttle:20,1,notes:')->name('note');
    Route::post('{exam}/token', 'token')->middleware('throttle:6,1,token:')->name('token');
    Route::get('{exam}/berita-acara/{format}', 'export')->whereIn('format', ['xlsx', 'pdf'])->middleware('throttle:10,1,minutes:')->name('export');
});
