<?php

namespace Tests\Feature;

use App\Http\Middleware\PacuSinkronGate;
use App\Jobs\KirimWaJob;
use App\Models\AuditLog;
use App\Models\PengajuanPercepatan;
use App\Models\Pinjaman;
use App\Models\RekeningTabungan;
use App\Models\SettingBunga;
use App\Models\SettingBungaTabungan;
use App\Models\SettingSimpanan;
use App\Models\ShuDetail;
use App\Models\ShuPeriode;
use App\Models\TabunganTransaksi;
use App\Models\User;
use App\Models\WaLog;
use App\Services\Gate\SinkronisasiAnggotaService;
use App\Services\Keuangan\ShuService;
use App\Services\Pinjaman\EligibilitasPinjamanService;
use App\Services\Pinjaman\PercepatanPinjamanService;
use App\Services\Wa\Gateway\WaGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

    public function test_api_dashboard_dengan_pengajuan_percepatan_lolos_strict_mode(): void
    {
        $this->seed();
        EligibilitasPinjamanService::resetCache();
        Model::shouldBeStrict(true);

        $anggota = $this->buatAnggota('TOP-930010');
        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id,
            'pengaju_user_id' => $anggota->user_id,
            'nominal' => 2_000_000,
            'tenor_bulan' => 4,
            'keperluan' => 'Uji API Dashboard strict mode',
            'persentase_bunga' => 1,
            'status' => 'aktif',
            'tanggal_pengajuan' => now()->subMonth(),
            'tanggal_pencairan' => now()->subMonth(),
        ]);
        $pinjaman->angsuran()->create([
            'cicilan_ke' => 1,
            'nominal_pokok' => 500_000,
            'nominal_bunga' => 20_000,
            'total_bayar' => 520_000,
            'status' => 'belum_bayar',
            'tanggal_jatuh_tempo' => now()->endOfMonth(),
        ]);
        PengajuanPercepatan::create([
            'pinjaman_id' => $pinjaman->id,
            'tipe' => 'perpanjang',
            'tenor_lama' => 4,
            'tenor_baru' => 6,
            'keterangan' => 'Mohon perpanjangan tenor',
            'status' => 'diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        $token = $anggota->user->createToken('uji')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('pengajuan_percepatan_menunggu.0.anggota.nama', $anggota->nama)
            ->assertJsonPath('pengajuan_percepatan_menunggu.0.tahapan.0.oleh', $anggota->nama);
    }

    public function test_setting_simpanan_dan_bunga_tabungan_tidak_bocor_memo_di_console(): void
    {
        SettingSimpanan::create(['jenis' => 'wajib', 'label' => 'Wajib', 'nominal' => 50_000]);
        $this->assertSame(50_000.0, SettingSimpanan::nominal('wajib'));

        // Simulasikan update dari proses lain (tanpa Eloquent event di proses ini).
        DB::table('setting_simpanan')->where('jenis', 'wajib')->update(['nominal' => 75_000]);
        $this->assertSame(75_000.0, SettingSimpanan::nominal('wajib'));

        SettingBungaTabungan::create([
            'persentase' => 2.00,
            'berlaku_dari_tanggal' => now()->subDays(2)->toDateString(),
            'keterangan' => 'Tarif awal',
        ]);
        SettingBungaTabungan::create([
            'persentase' => 3.50,
            'berlaku_dari_tanggal' => now()->addDay()->toDateString(),
            'keterangan' => 'Tarif besok',
        ]);

        $this->assertSame(2.0, SettingBungaTabungan::persentaseAktif());
        Carbon::setTestNow(now()->addDay());
        try {
            $this->assertSame(3.5, SettingBungaTabungan::persentaseAktif());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_shu_default_otomatis_mencatat_audit_tanpa_aktor_palsu(): void
    {
        $anggota = $this->buatAnggota('TOP-930011');
        $pengurus = User::factory()->create(['no_karyawan' => 'BEN-930011']);
        $this->actingAs($pengurus);

        $periode = ShuPeriode::create([
            'tahun_buku' => now()->subYear()->year,
            'total_shu' => 1_000_000,
            'pct_cadangan' => 20,
            'pct_jasa_simpanan' => 30,
            'pct_jasa_transaksi' => 20,
            'pct_pengurus' => 10,
            'pct_pengawas' => 5,
            'pct_pendidikan' => 5,
            'pct_sosial' => 5,
            'pct_wilker' => 5,
            'status' => 'final',
            'finalized_at' => now()->subDays(10),
            'batas_pilihan_at' => now()->subDay()->toDateString(),
        ]);

        ShuDetail::create([
            'shu_periode_id' => $periode->id,
            'anggota_id' => $anggota->id,
            'simp_pokok' => 50_000,
            'simp_wajib' => 450_000,
            'modal' => 500_000,
            'transaksi' => 0,
            'shu_modal' => 500_000,
            'shu_transaksi' => 0,
            'shu_bruto' => 500_000,
            'shu_bersih' => 500_000,
            'pilihan_anggota' => 'belum',
            'status_bayar' => 'belum',
        ]);

        $jumlah = app(ShuService::class)->terapkanDefaultLewatBatas($periode);
        $this->assertSame(1, $jumlah);

        $log = AuditLog::where('aksi', 'shu_default_cairkan_diterapkan')->latest('id')->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertNull($log->ip_address);
        $this->assertNull($log->user_agent);
    }

    public function test_enrich_dari_gate_aman_dari_duplikat_dan_string_kosong_gate_id(): void
    {
        $pemilikLama = User::factory()->create([
            'no_karyawan' => 'TOP-930012',
            'gate_id' => 'gate-unik-999',
        ]);
        $target = User::factory()->create([
            'no_karyawan' => 'TOP-930013',
            'gate_id' => null,
        ]);

        $svc = app(SinkronisasiAnggotaService::class);
        $svc->enrichDariGate($target, ['id' => 'gate-unik-999', 'name' => 'Target Baru']);
        $this->assertNull($target->fresh()->gate_id);
        $this->assertSame('Target Baru', $target->fresh()->name);

        $svc->enrichDariGate($target->fresh(), ['id' => '   ', 'name' => 'Target Kosong']);
        $this->assertNull($target->fresh()->gate_id);
        $this->assertSame('gate-unik-999', $pemilikLama->fresh()->gate_id);
    }

    public function test_percepatan_menolak_duplikasi_dan_pinjaman_sudah_percepatan(): void
    {
        Queue::fake();
        SettingBunga::firstOrCreate([], ['persentase' => 1.0, 'berlaku_dari_tanggal' => now()->subYear()]);
        $anggota = $this->buatAnggota('TOP-930014');
        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id,
            'pengaju_user_id' => $anggota->user_id,
            'nominal' => 1_000_000,
            'tenor_bulan' => 2,
            'keperluan' => 'Uji percepatan',
            'persentase_bunga' => 1,
            'status' => 'aktif',
            'sudah_pakai_percepatan' => true,
            'tanggal_pengajuan' => now()->subMonth(),
            'tanggal_pencairan' => now()->subMonth(),
        ]);

        $service = app(PercepatanPinjamanService::class);

        try {
            $service->ajukan($pinjaman, 'lunas_total', null, 'Uji ditolak');
            $this->fail('Seharusnya melempar RuntimeException karena sudah pernah pakai percepatan.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah pernah menggunakan hak', $e->getMessage());
        }

        $pengajuan = PengajuanPercepatan::create([
            'pinjaman_id' => $pinjaman->id,
            'tipe' => 'lunas_total',
            'tenor_lama' => 2,
            'keterangan' => 'Paksa',
            'status' => 'approved_bendahara',
            'tanggal_pengajuan' => now(),
        ]);

        $ketua = User::factory()->create(['no_karyawan' => 'KET-930014']);
        $this->actingAs($ketua);

        $this->expectException(RuntimeException::class);
        $service->approveKetua($pengajuan, 'Coba terapkan lagi', 'bulan_ini');
    }
}
