<?php

use App\Http\Controllers\AttemptController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\StudentController;
use App\Http\Middleware\LimitAttemptTraffic;
use Illuminate\Support\Facades\Route;

Route::middleware('can:guru')->prefix('guru/ujian')->name('exams.')->group(function () {
    Route::get('/', [ExamController::class, 'index'])->name('index');
    Route::get('baru', [ExamController::class, 'form'])->name('new');
    Route::post('simpan/{exam?}', [ExamController::class, 'save'])->name('save');
    Route::get('{exam}', [ExamController::class, 'show'])->name('show');
    Route::get('{exam}/ubah', [ExamController::class, 'form'])->name('edit');
    Route::get('{exam}/pratinjau', [ExamController::class, 'preview'])->name('preview');
    Route::post('{exam}/status', [ExamController::class, 'change'])->name('change');
});
Route::middleware('can:siswa')->prefix('siswa')->group(function () {
    Route::get('jadwal', [StudentController::class, 'index'])->name('student.index');
    Route::get('jadwal/{exam}', [StudentController::class, 'detail'])->name('student.exam');
    Route::post('jadwal/{exam}/mulai', [StudentController::class, 'start'])->middleware('throttle:8,1,start:')->name('student.start');
    Route::prefix('ujian/{attempt}')->whereNumber('attempt')->name('attempt.')->group(function () {
        Route::get('/', [AttemptController::class, 'shell'])->name('shell');
        Route::post('soal', [AttemptController::class, 'question'])->middleware(LimitAttemptTraffic::class)->name('question');
        Route::post('simpan', [AttemptController::class, 'save'])->middleware(LimitAttemptTraffic::class)->name('save');
        Route::post('koneksi', [AttemptController::class, 'heartbeat'])->middleware(LimitAttemptTraffic::class)->name('heartbeat');
        Route::post('gambar', [AttemptController::class, 'media'])->middleware(LimitAttemptTraffic::class)->name('media');
        Route::post('kumpulkan', [AttemptController::class, 'submit'])->middleware(LimitAttemptTraffic::class)->name('submit');
    });
});
