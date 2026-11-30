<?php

namespace Tests\Feature;

use App\Jobs\KirimWaJob;
use App\Models\Anggota;
use App\Models\User;
use App\Models\WaLog;
use App\Services\Security\PinSecurityService;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class KirimWaTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.wa.gateway' => 'baileys',
            'services.wa.url' => 'http://baileys-test:3000',
            'services.wa.token' => 'token-rahasia',
            'services.wa.timeout' => 5,
        ]);
    }

    private function gunakanWaha(): void
    {
        config([
            'services.wa.gateway' => 'waha',
            'services.waha.url' => 'https://waha-test.test',
            'services.waha.api_key' => 'kunci-waha',
            'services.waha.session' => 'waha',
            'services.waha.timeout' => 5,
            'services.waha.verify_tls' => true,
        ]);
    }

    public function test_normalisasi_nomor(): void
    {
        $this->assertSame('628123456789', KirimWaJob::normalisasi('0812-3456-789'));
        $this->assertSame('628123456789', KirimWaJob::normalisasi('628123456789'));
        $this->assertSame('628123456789', KirimWaJob::normalisasi('+62 812 3456 789'));
        $this->assertSame('628123456789', KirimWaJob::normalisasi('8123456789'));
        $this->assertNull(KirimWaJob::normalisasi(null));
        $this->assertNull(KirimWaJob::normalisasi('abc'));
        $this->assertNull(KirimWaJob::normalisasi('123'));
    }

    public function test_kirim_berhasil_mencatat_log(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        (new KirimWaJob('08123456789', null, 'tes_event', 'Halo tes'))->handle();

        $log = WaLog::sole();
        $this->assertSame('terkirim', $log->status);
        $this->assertSame('628123456789', $log->penerima);
        $this->assertSame('tes_event', $log->event);

        Http::assertSent(fn ($request) => $request['to'] === '628123456789'
            && $request->hasHeader('Authorization', 'Bearer token-rahasia'));
    }

    public function test_gagal_service_mati_mencatat_log_gagal(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        (new KirimWaJob('08123456789', null, 'tes_event', 'Halo tes'))->handle();

        $log = WaLog::sole();
        $this->assertSame('gagal', $log->status);
        $this->assertNotNull($log->error);
    }

    public function test_kirim_teks_lewat_waha(): void
    {
        $this->gunakanWaha();
        Http::fake(['*' => Http::response(['ok' => true])]);

        (new KirimWaJob('08123456789', null, 'tes_event', 'Halo WAHA'))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'https://waha-test.test/api/sendText'
            && $request->hasHeader('X-Api-Key', 'kunci-waha')
            && $request['session'] === 'waha'
            && $request['chatId'] === '628123456789@c.us'
            && $request['text'] === 'Halo WAHA');

        $this->assertSame('terkirim', WaLog::sole()->status);
    }

    public function test_dokumen_lewat_waha(): void
    {
        $this->gunakanWaha();
        Http::fake(['*' => Http::response(['ok' => true])]);
        Storage::fake('local');
        Storage::disk('local')->put('wa/bukti.pdf', 'ISI-PDF');

        (new KirimWaJob('08123456789', null, 'pinjaman_disetujui_ketua', 'Pesan caption', [
            'path' => 'wa/bukti.pdf',
            'filename' => 'Bukti-Peminjaman-1.pdf',
        ]))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'https://waha-test.test/api/sendFile'
            && $request->hasHeader('X-Api-Key', 'kunci-waha')
            && $request['session'] === 'waha'
            && $request['chatId'] === '628123456789@c.us'
            && $request['caption'] === 'Pesan caption'
            && $request['file']['mimetype'] === 'application/pdf'
            && $request['file']['filename'] === 'Bukti-Peminjaman-1.pdf'
            && base64_decode($request['file']['data']) === 'ISI-PDF');

        $this->assertSame('terkirim', WaLog::sole()->status);
        Storage::disk('local')->assertMissing('wa/bukti.pdf');
    }

    public function test_tanpa_nomor_dilewati(): void
    {
        Http::fake();

        (new KirimWaJob(null, null, 'tes_event', 'Halo tes'))->handle();

        Http::assertNothingSent();
        $this->assertSame('dilewati', WaLog::sole()->status);
    }

    public function test_keanggota_dispatch_job(): void
    {
        Queue::fake();
        $anggota = Anggota::create([
            'user_id' => User::factory()->create()->id,
            'no_anggota' => 'TST-WA-001',
            'nama' => 'Budi Wa',
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Operasional',
            'jabatan' => 'staff',
            'tanggal_mulai_kerja' => '2024-01-01',
            'tanggal_jadi_anggota' => '2024-01-01',
            'no_hp' => '08123456789',
            'status' => 'aktif',
        ]);

        WaService::keAnggota($anggota, 'tes_event', 'pesan');

        Queue::assertPushed(KirimWaJob::class);
    }

    public function test_dokumen_terkirim_dan_file_temp_terhapus(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        Storage::fake('local');
        Storage::disk('local')->put('wa/bukti.pdf', 'ISI-PDF');

        (new KirimWaJob('08123456789', null, 'pinjaman_disetujui_ketua', 'Pesan caption', [
            'path' => 'wa/bukti.pdf',
            'filename' => 'Bukti-Peminjaman-1.pdf',
        ]))->handle();

        Http::assertSent(fn ($request) => $request->url() === 'http://baileys-test:3000/send-document'
            && $request['to'] === '628123456789'
            && $request['filename'] === 'Bukti-Peminjaman-1.pdf'
            && base64_decode($request['base64']) === 'ISI-PDF');

        $log = WaLog::sole();
        $this->assertSame('terkirim', $log->status);
        Storage::disk('local')->assertMissing('wa/bukti.pdf');
    }

    public function test_dokumen_gagal_kirim_file_tetap_terhapus(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        Storage::fake('local');
        Storage::disk('local')->put('wa/bukti.pdf', 'ISI-PDF');

        (new KirimWaJob('08123456789', null, 'tes_event', 'pesan', [
            'path' => 'wa/bukti.pdf',
            'filename' => 'bukti.pdf',
        ]))->handle();

        $this->assertSame('gagal', WaLog::sole()->status);
        Storage::disk('local')->assertMissing('wa/bukti.pdf');
    }

    public function test_keanggotadokumen_menulis_file_dan_dispatch(): void
    {
        Queue::fake();
        Storage::fake('local');
        $anggota = Anggota::create([
            'user_id' => User::factory()->create()->id,
            'no_anggota' => 'TST-WA-002',
            'nama' => 'Budi Dokumen',
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Operasional',
            'jabatan' => 'staff',
            'tanggal_mulai_kerja' => '2024-01-01',
            'tanggal_jadi_anggota' => '2024-01-01',
            'no_hp' => '08123456789',
            'status' => 'aktif',
        ]);

        WaService::keAnggotaDokumen($anggota, 'tes_event', 'pesan', 'PDF-BYTES', 'bukti.pdf');

        Queue::assertPushed(KirimWaJob::class, fn (KirimWaJob $job) => true);
        $files = Storage::disk('local')->files('wa');
        $this->assertCount(1, $files);
        $this->assertSame('PDF-BYTES', Storage::disk('local')->get($files[0]));
    }

    public function test_format_wapesan_susun_formal_dan_mode_ringkas(): void
    {
        config([
            'koperasi.nama' => 'KOPERASI KARYAWAN',
            'koperasi.unit' => 'KARYA MANDIRI DUTA MALL BANJARMASIN',
        ]);

        $pesan = WaPesan::susun(
            'Ahmad Fauzi',
            'KRY-00123',
            "Pengajuan pinjaman Bapak/Ibu telah *DISETUJUI* oleh Pengurus Koperasi.\n\n"
            .WaPesan::rincian([
                'Nomor Referensi' => '#42',
                'Catatan' => null,
                'Nominal Disetujui' => WaPesan::rupiah(4_000_000),
            ]),
            perihal: 'PERSETUJUAN PENGAJUAN PINJAMAN',
        );

        $this->assertStringContainsString("*KOPERASI KARYAWAN*\n*KARYA MANDIRI DUTA MALL BANJARMASIN*", $pesan);
        $this->assertStringContainsString('*PERIHAL: PERSETUJUAN PENGAJUAN PINJAMAN*', $pesan);
        $this->assertStringContainsString("Yth. Bapak/Ibu Ahmad Fauzi\nNo. Karyawan : KRY-00123", $pesan);
        $this->assertStringContainsString("Dengan hormat,\n\nPengajuan pinjaman Bapak/Ibu", $pesan);
        $this->assertStringContainsString("• Nomor Referensi : #42\n• Nominal Disetujui : Rp 4.000.000", $pesan);
        $this->assertStringNotContainsString('Catatan :', $pesan);
        $this->assertStringNotContainsString('Kepada Yth.', $pesan);
        $this->assertStringNotContainsString('Sdr/i.', $pesan);

        $ringkas = WaPesan::susun(
            'Ahmad Fauzi',
            'KRY-00123',
            'Terlampir dokumen resmi.',
            perihal: 'BUKTI PEMINJAMAN',
            ringkas: true,
        );

        $this->assertStringContainsString('_Pesan otomatis Sistem Informasi Koperasi Karyawan._', $ringkas);
        $this->assertStringNotContainsString('Mohon tidak membalas.', $ringkas);
    }

    public function test_wapesan_tanggal_selalu_berbahasa_indonesia(): void
    {
        $localeAwal = Carbon::getLocale();
        Carbon::setLocale('en');

        try {
            $this->assertSame('28 November 2026', WaPesan::tanggal('2026-11-28'));
            $this->assertSame('Mei 2026', WaPesan::bulanTahun('2026-05-10'));
            $this->assertSame('-', WaPesan::tanggal(null));
        } finally {
            Carbon::setLocale($localeAwal);
        }
    }

    public function test_wapesan_kepengurus_hanya_kirim_ke_role_bertugas_dan_mengecualikan_pemohon(): void
    {
        Queue::fake();

        foreach (['sekretaris', 'bendahara', 'ketua_koperasi'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $sekretaris = $this->buatAnggota('SEK-900011', ['nama' => 'Siti Sekretaris', 'no_hp' => '081200000011']);
        $sekretaris->user->assignRole('sekretaris');

        $bendahara = $this->buatAnggota('BEN-900012', ['nama' => 'Budi Bendahara', 'no_hp' => '081200000012']);
        $bendahara->user->assignRole('bendahara');

        $ketua = $this->buatAnggota('KET-900013', ['nama' => 'Hendra Ketua', 'no_hp' => '081200000013']);
        $ketua->user->assignRole('ketua_koperasi');

        WaService::kePengurus(
            'pinjaman_diajukan',
            fn (User $user, string $jabatan) => WaPesan::susun(
                $user->anggota->nama,
                null,
                'Mohon verifikasi.',
                perihal: 'VERIFIKASI PENGAJUAN PINJAMAN',
                jabatan: $jabatan,
            ),
            roles: 'sekretaris',
            kecualiUserId: $ketua->user_id,
        );

        Queue::assertPushed(KirimWaJob::class, 1);
        Queue::assertPushed(KirimWaJob::class, function (KirimWaJob $job) {
            $p = $this->propertiWa($job);

            return $p['noHp'] === '081200000011'
                && str_contains($p['pesan'], "Yth. Bapak/Ibu Siti Sekretaris\nJabatan : Sekretaris Koperasi");
        });
    }

    public function test_security_alert_pin_mengirim_wa_resmi_saat_terkunci(): void
    {
        Queue::fake();

        $anggota = $this->buatAnggota('PIN-900001', ['nama' => 'Rina Karyawan', 'no_hp' => '081200000021']);
        $user = $anggota->user;
        $user->update(['pin' => '123456', 'pin_failed_attempts' => 3]);

        $request = Request::create('/pin/verify', 'POST', [], [], [], ['REMOTE_ADDR' => '10.10.1.5']);
        app(PinSecurityService::class)->handleFailedThreshold($user->fresh('anggota'), $request);

        Queue::assertPushed(KirimWaJob::class, function (KirimWaJob $job) {
            $p = $this->propertiWa($job);

            return $p['event'] === 'security_alert_pin'
                && $p['noHp'] === '081200000021'
                && str_contains($p['pesan'], '*PERIHAL: PEMBERITAHUAN KEAMANAN AKUN (PIN)*')
                && str_contains($p['pesan'], 'Yth. Bapak/Ibu Rina Karyawan')
                && str_contains($p['pesan'], '• Alamat IP : 10.10.1.5');
        });
    }
}
