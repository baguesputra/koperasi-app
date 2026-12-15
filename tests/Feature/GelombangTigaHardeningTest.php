<?php

namespace Tests\Feature;

use App\Http\Middleware\PacuSinkronGate;
use App\Jobs\KirimWaJob;
use App\Models\AuditLog;
use App\Models\RekeningTabungan;
use App\Models\TabunganTransaksi;
use App\Models\WaLog;
use App\Services\Wa\Gateway\WaGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class GelombangTigaHardeningTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    public function test_tabungan_transaksi_keterangan_menerima_teks_lebih_dari_255_karakter(): void
    {
        $anggota = $this->buatAnggota('TOP-930001');
        $rekening = RekeningTabungan::create([
            'anggota_id' => $anggota->id,
            'no_rekening' => 'TAB-930001',
            'status' => 'aktif',
            'saldo' => 500_000,
            'suku_bunga_saat_buka' => 3.0,
            'versi_syarat' => 'v1',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now()->toDateString(),
            'tanggal_buka' => now()->toDateString(),
        ]);

        $keteranganPanjang = str_repeat('Setoran rutin anggota 🙏 ', 22);
        $this->assertGreaterThan(400, mb_strlen($keteranganPanjang));

        $trx = TabunganTransaksi::create([
            'rekening_tabungan_id' => $rekening->id,
            'anggota_id' => $anggota->id,
            'no_bukti' => 'TAB-IN-930001',
            'jenis' => 'setor',
            'kanal' => 'tunai',
            'nominal' => 100_000,
            'saldo_sebelum' => 400_000,
            'saldo_sesudah' => 500_000,
            'tanggal' => now()->toDateString(),
            'keterangan' => $keteranganPanjang,
        ]);

        $this->assertSame($keteranganPanjang, $trx->fresh()->keterangan);
    }

    public function test_kirim_wa_job_menyimpan_error_panjang_utf8_tanpa_korupsi(): void
    {
        $errorPanjang = str_repeat('Gagal kirim pesan ✅ ', 80); // > 1000 karakter multibyte UTF-8
        $mock = $this->createMock(WaGateway::class);
        $mock->method('sendText')->willThrowException(new RuntimeException($errorPanjang));
        $this->app->instance(WaGateway::class, $mock);

        $job = new KirimWaJob('081234567890', null, 'uji_gelombang_3', 'Halo');
        $job->handle();

        $log = WaLog::where('event', 'uji_gelombang_3')->firstOrFail();
        $this->assertSame('gagal', $log->status);
        $this->assertTrue(mb_check_encoding($log->error, 'UTF-8'));
        $this->assertLessThanOrEqual(1000, mb_strlen($log->error));
        $this->assertGreaterThan(255, mb_strlen($log->error));
    }

    public function test_audit_log_user_agent_utf8_tidak_terpotong_korup(): void
    {
        $uaPanjang = str_repeat('Browser🚀/', 70); // > 500 karakter multibyte
        $request = Request::create('/uji-audit', 'GET', [], [], [], [
            'HTTP_USER_AGENT' => $uaPanjang,
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $this->app->instance('request', $request);

        $log = AuditLog::catat('uji_ua_utf8', 'Pengujian mb_substr user agent');

        $this->assertNotNull($log);
        $this->assertTrue(mb_check_encoding($log->user_agent, 'UTF-8'));
        $this->assertSame(500, mb_strlen($log->user_agent));
    }

    public function test_pacu_sinkron_gate_bisa_dinonaktifkan_dan_lock_cache_add_atomik(): void
    {
        Cache::forget('gate_tick_at');
        config(['services.gate.web_runner_enabled' => false]);

        $middleware = new PacuSinkronGate;
        $middleware->terminate(Request::create('/dashboard', 'GET'), new Response('OK', 200));

        $this->assertFalse(Cache::has('gate_tick_at'));
        $this->assertTrue(Cache::add('gate_tick_at', now()->timestamp, 60));
        $this->assertFalse(Cache::add('gate_tick_at', now()->timestamp, 60));
    }

    public function test_jadwal_retention_pruning_dan_shu_terdaftar_di_schedule_list(): void
    {
        $exitCode = Artisan::call('schedule:list');
        $output = Artisan::output();

        $this->assertSame(0, $exitCode);
        foreach ([
            'shu:terapkan-default-lewat-batas',
            'prune:idempotency-keys',
            'prune:mobile-sso-ephemeral',
            'prune:wa-logs',
            'prune:gate-sync-logs',
            'sanctum:prune-expired',
            'queue:prune-failed',
            'queue:prune-batches',
        ] as $task) {
            $this->assertStringContainsString($task, $output);
        }
    }
}
