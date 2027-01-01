<?php

use App\Http\Controllers\GradesController;
use App\Http\Controllers\ResultController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:guru')->prefix('guru/nilai')->name('grades.')->group(function () {
    Route::get('/', [GradesController::class, 'index'])->name('index');
    Route::get('ekspor/{format}', [GradesController::class, 'export'])->whereIn('format', ['xlsx', 'csv', 'pdf'])->middleware('throttle:18,1,grades:')->name('export');
    Route::get('{exam}', [GradesController::class, 'show'])->whereNumber('exam')->name('show');
    Route::post('{exam}/publikasi', [GradesController::class, 'publish'])->name('publish');
    Route::get('{exam}/{attempt}', [GradesController::class, 'review'])->whereNumber('attempt')->name('review');
    Route::post('{exam}/{attempt}/esai', [GradesController::class, 'score'])->name('score');
    Route::post('{exam}/{attempt}/hitung', [GradesController::class, 'regrade'])->name('regrade');
});
Route::middleware('can:siswa')->prefix('siswa/hasil')->group(function () {
    Route::get('/', [ResultController::class, 'index'])->name('student.results');
    Route::get('{attempt}', [ResultController::class, 'review'])->whereNumber('attempt')->name('student.result');
    Route::get('{attempt}/gambar/{id}', [ResultController::class, 'media'])->whereNumber('attempt')->whereUuid('id')->name('student.result.media');
});
