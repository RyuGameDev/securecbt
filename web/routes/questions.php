<?php

use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuestionExchangeController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:guru')->group(function () {
    Route::get('media/{id}', [QuestionController::class, 'media'])->whereUuid('id')->name('teacher.media');
    Route::prefix('guru/soal')->name('questions.')->group(function () {
        Route::get('/', [QuestionController::class, 'index'])->name('index');
        Route::get('pertukaran', [QuestionExchangeController::class, 'show'])->name('exchange');
        Route::get('ekspor', [QuestionExchangeController::class, 'export'])->name('export');
        Route::post('impor', [QuestionExchangeController::class, 'import'])->middleware('throttle:10,1,qimport:')->name('import');
        Route::get('baru', [QuestionController::class, 'form'])->name('new');
        Route::post('gambar', [QuestionController::class, 'upload'])->middleware('throttle:40,1,qupload:')->name('upload');
        Route::post('simpan/{question?}', [QuestionController::class, 'save'])->whereNumber('question')->name('save');
        Route::post('arsip', [QuestionController::class, 'archive'])->name('archive');
        Route::get('{question}', [QuestionController::class, 'show'])->whereNumber('question')->name('show');
        Route::get('{question}/ubah', [QuestionController::class, 'form'])->whereNumber('question')->name('edit');
        Route::post('{question}/salin', [QuestionController::class, 'copy'])->whereNumber('question')->name('copy');
    });
});
