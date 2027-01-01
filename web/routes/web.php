<?php

use App\Http\Controllers\AcademicController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AndroidController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ReleaseController;
use App\Http\Controllers\SebController;
use App\Http\Controllers\SessionScheduleController;
use App\Http\Controllers\SystemController;
use App\Http\Middleware\ProveAndroid;
use App\Http\Middleware\ProveSeb;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/masuk');
Route::get('/konfigurasi/{exam}/{profile}.seb', [SebController::class, 'download'])->middleware(['signed', 'throttle:1500,1,sebfile:'])->name('seb.file');
Route::view('/keluar-seb/{key}', 'student.quit')->whereUuid('key')->name('seb.quit');
Route::get('/identitas-sekolah', [AndroidController::class, 'info'])->middleware('throttle:1200,1,school:')->name('school.config');
Route::get('/aplikasi', [ReleaseController::class, 'portal'])->name('download');
Route::get('/aplikasi/android/{release}', [ReleaseController::class, 'download'])->whereNumber('release')->middleware('throttle:900,1,apk:')->name('apk.download');
Route::middleware('guest')->group(function () {
    Route::view('/masuk', 'auth.login')->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:login')->name('login.store');
});
Route::middleware(['auth', 'active', ProveAndroid::class, ProveSeb::class])->group(function () {
    require __DIR__.'/clients.php';
    require __DIR__.'/monitor.php';
    require __DIR__.'/questions.php';
    require __DIR__.'/exams.php';
    require __DIR__.'/grades.php';
    require __DIR__.'/security.php';
    Route::post('/keluar', [AuthController::class, 'logout'])->name('logout');
    Route::view('/profil', 'auth.profile')->name('profile');
    Route::post('/profil/sandi', [AuthController::class, 'password'])->middleware('throttle:6,1,password:')->name('password.update');
    Route::get('/beranda', DashboardController::class)->name('dashboard');
    Route::get('/guru/kelas', [AcademicController::class, 'teacher'])->middleware('can:guru')->name('teacher.assignments');
    Route::middleware('can:developer')->prefix('admin')->group(function () {
        Route::get('sesi/{exam}', [SessionScheduleController::class, 'edit'])->whereNumber('exam')->name('sessions.edit');
        Route::post('sesi/{exam}', [SessionScheduleController::class, 'update'])->whereNumber('exam')->middleware('throttle:30,1,schedules:')->name('sessions.update');
        Route::get('akademik/{section?}', [AcademicController::class, 'index'])->name('academic.index');
        Route::post('akademik/{section}', [AcademicController::class, 'store'])->name('academic.store');
        Route::post('akademik/{section}/{id}', [AcademicController::class, 'change'])->whereNumber('id')->name('academic.change');
        Route::get('pengguna', [AccountController::class, 'index'])->name('accounts.index');
        Route::get('pengguna/baru', [AccountController::class, 'form'])->name('accounts.new');
        Route::get('pengguna/{id}', [AccountController::class, 'form'])->whereNumber('id')->name('accounts.edit');
        Route::post('pengguna/simpan/{id?}', [AccountController::class, 'save'])->whereNumber('id')->name('accounts.save');
        Route::post('pengguna/operasi', [AccountController::class, 'bulk'])->middleware('throttle:60,1,bulk:')->name('accounts.bulk');
        Route::get('impor', [ImportController::class, 'index'])->name('imports.index');
        Route::get('impor/template/{kind}', [ImportController::class, 'template'])->name('imports.template');
        Route::post('impor', [ImportController::class, 'preview'])->middleware('throttle:10,1,imports:')->name('imports.preview');
        Route::get('impor/{batch}', [ImportController::class, 'show'])->whereUuid('batch')->name('imports.show');
        Route::post('impor/{batch}', [ImportController::class, 'apply'])->whereUuid('batch')->name('imports.apply');
        Route::get('impor/{batch}/kesalahan', [ImportController::class, 'errors'])->whereUuid('batch')->name('imports.errors');
        Route::get('pengguna/ekspor', [AccountController::class, 'export'])->name('accounts.export');
        Route::post('aplikasi/android', [ReleaseController::class, 'create'])->middleware('throttle:6,1,apkupload:')->name('distribution.apk');
        Route::post('aplikasi/android/{release}', [ReleaseController::class, 'publish'])->whereNumber('release')->name('distribution.publish');
        Route::get('sistem', [SystemController::class, 'index'])->name('system.index');
        Route::post('sistem/media', [SystemController::class, 'run'])->middleware('throttle:8,1,mediaadmin:')->name('system.run');
        Route::get('audit', [DashboardController::class, 'audit'])->name('audit.index');
    });
});
