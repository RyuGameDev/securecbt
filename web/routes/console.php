<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    DB::table('system_settings')->updateOrInsert(['name' => 'cron_at'], ['value' => now()->toDateTimeString(), 'updated_at' => now()]);
})->everyMinute()->name('cbt:cron');
Schedule::call(fn () => DB::table('import_batches')->where('expires_at', '<', now())->delete())->hourly()->name('cbt:hapus-impor');
Schedule::call(fn () => DB::table('exam_unlock_codes')->where('expires_at', '<', now()->subDay())->delete())->daily()->name('cbt:hapus-kode');
Schedule::command('cbt:media warm --limit=10')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('cbt:media cleanup --days=7')->dailyAt('02:15')->withoutOverlapping(30);
Schedule::command('cbt:finalize')->everyMinute()->withoutOverlapping(5);

Schedule::call(function () {
    DB::table('attempt_request_limits')->where('expires_at', '<', now()->subMinutes(5)->timestamp)->limit(5000)->delete();
    DB::table('request_nonces')->where('expires_at', '<', now())->limit(5000)->delete();
    DB::table('client_challenges')->where('expires_at', '<', now())->limit(3000)->delete();
    DB::table('client_sessions')->where('expires_at', '<', now()->subDay())->limit(3000)->delete();
})->everyFiveMinutes()->name('cbt:bersihkan-klien')->withoutOverlapping(10);
Schedule::command('cbt:android-trust')->everyFiveMinutes()->withoutOverlapping(10)
    ->when(fn () => config('exam.android.enabled') && config('exam.android.certificates') &&
       ! DB::table('android_trust')->where('valid_until', '>', now()->addMinutes(10))->exists());

Schedule::command('cbt:retention --apply --limit=1000')->dailyAt('02:40')
    ->when(fn () => config('privacy.automatic') && ! config('privacy.hold'))->withoutOverlapping(30);
Schedule::call(function () {
    if (config('session.driver') === 'database') {
        DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime') + 60)->timestamp)
            ->limit(2500)->delete();
    }
})->hourly()->name('cbt:bersihkan-sesi');
