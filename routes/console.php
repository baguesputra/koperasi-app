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

$hapusPerChunkId = static function (string $table, string $kolomTanggal, $batas, int $chunk = 500, int $maxBatch = 100): void {
    for ($i = 0; $i < $maxBatch; $i++) {
        $ids = DB::table($table)->where($kolomTanggal, '<', $batas)->limit($chunk)->pluck('id');
        if ($ids->isEmpty()) {
            break;
        }
        DB::table($table)->whereIn('id', $ids->all())->delete();
    }
};

Schedule::command('gate:sinkron-master')->dailyAt(
    GateSyncSetting::current()->master_daily_at ?? '02:00'
)->timezone('Asia/Makassar')
    ->when(fn () => GateSyncSetting::current()->schedule_enabled)
    ->withoutOverlapping()->onOneServer();

Schedule::command('tabungan:posting-bunga')
    ->monthlyOn(1, '00:30')
    ->timezone('Asia/Makassar')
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
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () {
    $batas = now();
    for ($i = 0; $i < 200; $i++) {
        $rows = DB::table('idempotency_keys')
            ->where('expires_at', '<', $batas)
            ->limit(250)
            ->get(['key', 'user_id']);
        if ($rows->isEmpty()) {
            break;
        }
        DB::table('idempotency_keys')
            ->where(function ($q) use ($rows) {
                foreach ($rows as $row) {
                    $q->orWhere(fn ($sub) => $sub->where('key', $row->key)->where('user_id', $row->user_id));
                }
            })
            ->delete();
    }
})->name('prune:idempotency-keys')
    ->dailyAt('01:15')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () use ($hapusPerChunkId) {
    $batas = now()->subDay();
    $hapusPerChunkId('mobile_sso_codes', 'expires_at', $batas);
    $hapusPerChunkId('mobile_sso_transactions', 'expires_at', $batas);
})->name('prune:mobile-sso-ephemeral')
    ->dailyAt('01:20')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () use ($hapusPerChunkId) {
    $hapusPerChunkId('wa_logs', 'created_at', now()->subDays(180));
})->name('prune:wa-logs')
    ->dailyAt('01:30')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::call(function () use ($hapusPerChunkId) {
    $hapusPerChunkId('gate_sync_logs', 'created_at', now()->subDays(60));
})->name('prune:gate-sync-logs')
    ->dailyAt('01:35')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('sanctum:prune-expired', ['--hours' => 24])
    ->dailyAt('01:40')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-failed', ['--hours' => 168])
    ->dailyAt('01:45')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();

Schedule::command('queue:prune-batches', ['--hours' => 168])
    ->dailyAt('01:50')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping()
    ->onOneServer();
