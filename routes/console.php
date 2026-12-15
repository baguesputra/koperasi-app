<?php

use App\Models\GateSyncLog;
use App\Models\GateSyncSetting;
use App\Models\ShuPeriode;
use App\Services\Keuangan\ShuService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('gate:sinkron-anggota')->everyMinute()
    ->when(function () {
        $set = GateSyncSetting::current();
        if (! $set->schedule_enabled) {
            return false;
        }
        $interval = max(5, (int) ($set->karyawan_interval_minutes ?? 15));
        $last = GateSyncLog::where('kind', 'karyawan')
            ->where('source', 'jadwal')->latest()->value('created_at');

        return ! $last || $last->lt(now()->subMinutes($interval));
    })->withoutOverlapping()->onOneServer();

Schedule::command('gate:sinkron-master')->dailyAt(
    GateSyncSetting::current()->master_daily_at ?? '02:00'
)->when(fn () => GateSyncSetting::current()->schedule_enabled)
    ->withoutOverlapping()->onOneServer();

Schedule::command('tabungan:posting-bunga')
    ->monthlyOn(1, '00:30')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    $shuService = app(ShuService::class);
    ShuPeriode::where('status', 'final')
        ->whereNotNull('batas_pilihan_at')
        ->where('batas_pilihan_at', '<', now()->toDateString())
        ->get()
        ->each(fn (ShuPeriode $periode) => $shuService->terapkanDefaultLewatBatas($periode));
})->name('shu:terapkan-default-lewat-batas')
    ->dailyAt('00:15')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    DB::table('idempotency_keys')->where('expires_at', '<', now())->delete();
})->name('prune:idempotency-keys')
    ->dailyAt('01:15')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    $batas = now()->subDay();
    DB::table('mobile_sso_codes')->where('expires_at', '<', $batas)->delete();
    DB::table('mobile_sso_transactions')->where('expires_at', '<', $batas)->delete();
})->name('prune:mobile-sso-ephemeral')
    ->dailyAt('01:20')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    DB::table('wa_logs')->where('created_at', '<', now()->subDays(180))->delete();
})->name('prune:wa-logs')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    DB::table('gate_sync_logs')->where('created_at', '<', now()->subDays(60))->delete();
})->name('prune:gate-sync-logs')
    ->dailyAt('01:35')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired', ['--hours' => 24])
    ->dailyAt('01:40')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-failed', ['--hours' => 168])
    ->dailyAt('01:45')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-batches', ['--hours' => 168])
    ->dailyAt('01:50')
    ->withoutOverlapping()
    ->onOneServer();
