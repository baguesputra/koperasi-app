<?php

namespace Tests\Feature;

use App\Http\Resources\PinjamanResource;
use App\Models\Anggota;
use App\Models\KasKoperasi;
use App\Models\PengajuanAktivasi;
use App\Models\Pinjaman;
use App\Models\RekeningAnggota;
use App\Models\RekeningTabungan;
use App\Models\ShuPencairanBatch;
use App\Models\ShuPeriode;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Anggota\PengajuanAktivasiService;
use App\Services\Anggota\ReaktivasiService;
use App\Services\Anggota\ResignService;
use App\Services\Keuangan\ShuService;
use App\Services\Pinjaman\PercepatanPinjamanService;
use App\Services\Security\PinSecurityService;
use App\Services\Tabungan\TabunganTransaksiService;
use Database\Seeders\KasKoperasiSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingBungaSeeder;
use Database\Seeders\SettingLimitPinjamanSeeder;
use Database\Seeders\SettingSimpananSeeder;
use Database\Seeders\SettingTabunganSeeder;
use Database\Seeders\TabelTenorSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class PreLiveAuthorizationMatrixTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            PermissionSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
            TabelTenorSeeder::class,
            SettingBungaSeeder::class,
            SettingLimitPinjamanSeeder::class,
            SettingSimpananSeeder::class,
            SettingTabunganSeeder::class,
            KasKoperasiSeeder::class,
        ]);
    }

    public function test_api_preview_pinjaman_memerlukan_izin_bendahara_atau_ketua(): void
    {
        $anggota = $this->buatAnggota('TOP-950001');
        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id,
            'pengaju_user_id' => $anggota->user_id,
            'nominal' => 2_000_000,
            'nominal_diminta' => 2_000_000,
            'tenor_bulan' => 4,
            'tenor_diminta' => 4,
            'persentase_bunga' => 1.0,
            'keperluan' => 'Uji preview otorisasi',
            'status' => 'diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        $tokAnggota = $anggota->user->createToken('uji')->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$tokAnggota}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->postJson("/api/v1/pengurus/pinjaman/{$pinjaman->id}/preview", [])
            ->assertForbidden();

        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $tokBen = $bendahara->createToken('uji')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$tokBen}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->postJson("/api/v1/pengurus/pinjaman/{$pinjaman->id}/preview", [])
            ->assertOk()
            ->assertJsonStructure(['nominal', 'tenor_bulan', 'kas_saldo', 'kas_sisa']);
    }

    public function test_biometric_verified_tidak_bisa_bypass_lockout_pin_api(): void
    {
        Queue::fake();
        $anggota = $this->buatAnggota('TOP-950002');
        RekeningAnggota::create([
            'anggota_id' => $anggota->id,
            'nama_bank' => 'BCA',
            'no_rekening' => '1234567890',
            'atas_nama' => $anggota->nama,
            'is_default' => true,
        ]);

        app(PinSecurityService::class)->setupPin($anggota->user, '123456');
        $anggota->user->update([
            'pin_failed_attempts' => 3,
            'pin_locked_until' => now()->addMinutes(10),
        ]);

        $token = $anggota->user->createToken('mobile')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->postJson('/api/v1/pinjaman', [
                'nominal' => 1_000_000,
                'tenor_bulan' => 3,
                'keperluan' => 'Bypass lockout tes',
                'rekening_mode' => 'tersimpan',
                'rekening_id' => $anggota->rekening()->first()->id,
                'persetujuan' => true,
                'biometric_verified' => true,
            ])
            ->assertStatus(423)
            ->assertJsonPath('status', 'locked_out');

        // Akun yang tidak terkunci tetap boleh memakai biometric_verified: true (parity koperasi-mobile)
        $anggota->user->update(['pin_failed_attempts' => 0, 'pin_locked_until' => null]);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->postJson('/api/v1/pinjaman', [
                'nominal' => 1_000_000,
                'tenor_bulan' => 3,
                'keperluan' => 'Biometric normal tes',
                'rekening_mode' => 'tersimpan',
                'rekening_id' => $anggota->rekening()->first()->id,
                'persetujuan' => true,
                'biometric_verified' => true,
            ])
            ->assertCreated();
    }

    public function test_sekretaris_dilarang_mengubah_atau_mematikan_semua_akun_super_admin_dan_nonaktif_cabut_token(): void
    {
        $secondSuperAdmin = User::factory()->create([
            'no_karyawan' => 'SPADM-000099',
            'status' => 'aktif',
        ]);
        $secondSuperAdmin->assignRole('super_admin');
        $secondSuperAdmin->createToken('device-1');

        $this->masuk('ADM-000001');
        session(['auth.password_confirmed_at' => time()]);

        $this->put(route('pengaturan.pengguna.update', $secondSuperAdmin->id), [
            'name' => 'Dibajak',
            'no_karyawan' => 'SPADM-000099',
            'role' => 'anggota',
            'status' => 'nonaktif',
        ])->assertSessionHasErrors(['pengguna']);
        $this->assertTrue($secondSuperAdmin->fresh()->hasRole('super_admin'));

        $this->post(route('pengaturan.pengguna.reset-password', $secondSuperAdmin->id), ['password' => 'Hack12345!'])
            ->assertSessionHasErrors(['pengguna']);
        $this->post(route('pengaturan.pengguna.reset-pin', $secondSuperAdmin->id))
            ->assertSessionHasErrors(['pengguna']);
        $this->post(route('pengaturan.pengguna.toggle-status', $secondSuperAdmin->id))
            ->assertSessionHasErrors(['pengguna']);
        $this->delete(route('pengaturan.pengguna.destroy', $secondSuperAdmin->id))
            ->assertSessionHasErrors(['pengguna']);

        // Nonaktifkan akun biasa lewat update() wajib mencabut token Sanctum-nya
        $target = $this->buatAnggota('TOP-950099')->user;
        $target->createToken('device-biasa');

        $this->put(route('pengaturan.pengguna.update', $target->id), [
            'name' => $target->name,
            'no_karyawan' => $target->no_karyawan,
            'email' => $target->email,
            'role' => 'anggota',
            'status' => 'nonaktif',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id]);
    }

    public function test_shu_simpan_rincian_pengelola_menolak_melebihi_alokasi(): void
    {
        $ben = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $periode = ShuPeriode::create([
            'tahun_buku' => 2027,
            'total_shu' => 10_000_000,
            'pct_cadangan' => 0.25,
            'pct_jasa_simpanan' => 0.20,
            'pct_jasa_transaksi' => 0.25,
            'pct_pengurus' => 0.10, // alokasi maks 1.000.000
            'pct_pengawas' => 0.05, // alokasi maks 500.000
            'pct_pendidikan' => 0.05,
            'pct_sosial' => 0.05,
            'pct_wilker' => 0.05,
            'status' => 'draft',
        ]);

        $svc = app(ShuService::class);

        $this->expectException(RuntimeException::class);
        $svc->simpanRincianPengelola(
            $periode,
            [['nama' => 'Ketua', 'jabatan' => 'Ketua', 'nominal' => 1_500_000]],
            [['nama' => 'Pengawas 1', 'nominal' => 100_000]],
            $ben->id,
        );
    }

    public function test_tabungan_setor_tunai_dan_batal_transaksi_tolak_self_approval(): void
    {
        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $anggotaBen = Anggota::firstOrCreate(
            ['user_id' => $bendahara->id],
            [
                'no_anggota' => 'ANG-BEN-99',
                'no_karyawan' => $bendahara->no_karyawan,
                'nama' => $bendahara->name,
                'cabang' => 'Banjarmasin',
                'unit_bisnis' => 'Pengurus',
                'jabatan' => 'Bendahara',
                'tanggal_mulai_kerja' => now()->subYears(3),
                'tanggal_jadi_anggota' => now()->subYears(3),
                'status' => 'aktif',
            ]
        );
        $rekBen = RekeningTabungan::create([
            'anggota_id' => $anggotaBen->id,
            'no_rekening' => 'TAB-SELF-0001',
            'status' => 'aktif',
            'saldo' => 100_000,
            'suku_bunga_saat_buka' => 2.0,
            'versi_syarat' => 'v1',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now(),
            'tanggal_buka' => now(),
        ]);

        $svc = app(TabunganTransaksiService::class);

        // Setor tunai pada rekening sendiri wajib ditolak
        $gagalSetor = false;
        try {
            $svc->catatSetorTunai($rekBen, 50_000, 'bank', now()->toDateString(), 'Self deposit', null, $bendahara->id);
        } catch (RuntimeException) {
            $gagalSetor = true;
        }
        $this->assertTrue($gagalSetor, 'catatSetorTunai harus menolak aktor pemilik rekening.');

        // Setor oleh aktor lain boleh, lalu batal oleh pemilik sendiri wajib ditolak
        $superAdmin = User::where('no_karyawan', 'SPADM-000001')->firstOrFail();
        $trx = $svc->catatSetorTunai($rekBen, 50_000, 'bank', now()->toDateString(), 'Setor sah', null, $superAdmin->id);

        $gagalBatal = false;
        try {
            $svc->batalkanTransaksi($trx, 'Coba storno sendiri', $bendahara->id);
        } catch (RuntimeException) {
            $gagalBatal = true;
        }
        $this->assertTrue($gagalBatal, 'batalkanTransaksi harus menolak aktor pemilik rekening.');
    }

    public function test_resign_reaktivasi_dan_update_anggota_tolak_self_processing_serta_izin_ketat(): void
    {
        Queue::fake();
        $sekretaris = User::where('no_karyawan', 'ADM-000001')->firstOrFail();
        $anggotaSek = Anggota::create([
            'user_id' => $sekretaris->id,
            'no_anggota' => 'ANG-SEK-001',
            'no_karyawan' => $sekretaris->no_karyawan,
            'nama' => $sekretaris->name,
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Pengurus',
            'jabatan' => 'Sekretaris',
            'tanggal_mulai_kerja' => now()->subYears(3),
            'tanggal_jadi_anggota' => now()->subYears(3),
            'status' => 'aktif',
        ]);
        Simpanan::create([
            'anggota_id' => $anggotaSek->id,
            'jenis' => 'pokok',
            'jumlah' => 50_000,
            'bulan_periode' => now()->format('Y-m'),
            'tanggal_input' => now(),
            'input_by' => $sekretaris->id,
        ]);

        // Self resign ditolak
        $gagalResign = false;
        try {
            app(ResignService::class)->proses($anggotaSek, 'Coba resign sendiri', now()->toDateString(), $sekretaris);
        } catch (RuntimeException) {
            $gagalResign = true;
        }
        $this->assertTrue($gagalResign);

        // Self update data anggota/limit_custom ditolak 403 di web & API
        $this->actingAs($sekretaris);
        $this->put(route('anggota.update', $anggotaSek->id), [
            'tanggal_jadi_anggota' => now()->subYears(3)->toDateString(),
            'status' => 'aktif',
            'limit_custom' => 99_000_000,
            'limit_custom_keterangan' => 'Naikkan sendiri',
        ])->assertForbidden();

        $tokSek = $sekretaris->createToken('sek')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$tokSek}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->putJson("/api/v1/pengurus/anggota/{$anggotaSek->id}", [
                'tanggal_jadi_anggota' => now()->subYears(3)->toDateString(),
                'status' => 'aktif',
                'limit_custom' => 99_000_000,
                'limit_custom_keterangan' => 'Naikkan sendiri',
            ])->assertForbidden();

        // API reaktivasi ditolak jika hanya punya anggota.kelola tanpa anggota.resign
        $target = $this->buatAnggota('TOP-950010');
        $target->update(['status' => 'resign']);
        $onlyKelola = User::factory()->create(['no_karyawan' => 'KLL-950010']);
        $onlyKelola->givePermissionTo('anggota.kelola');
        $tokKelola = $onlyKelola->createToken('kelola')->plainTextToken;
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$tokKelola}")
            ->withHeader('Idempotency-Key', Str::uuid()->toString())
            ->postJson("/api/v1/pengurus/anggota/{$target->id}/reaktivasi", [
                'alasan_reaktivasi' => 'Coba reaktivasi tanpa izin resign',
            ])->assertForbidden();

        // Self reaktivasi ditolak walau berstatus resign
        $gagalReaktivasi = false;
        $anggotaSek->update(['status' => 'resign']);
        try {
            app(ReaktivasiService::class)->proses($anggotaSek, 'Aktifkan sendiri', $sekretaris);
        } catch (RuntimeException) {
            $gagalReaktivasi = true;
        }
        $this->assertTrue($gagalReaktivasi);
    }

    public function test_bukti_non_allowlisted_mime_dipaksa_download_dengan_nosniff(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('shu/xss.html', '<script>alert(1)</script>');

        $shu = ShuPeriode::create([
            'tahun_buku' => 2028,
            'total_shu' => 10_000_000,
            'pct_cadangan' => 0.25,
            'pct_jasa_simpanan' => 0.20,
            'pct_jasa_transaksi' => 0.25,
            'pct_pengurus' => 0.10,
            'pct_pengawas' => 0.05,
            'pct_pendidikan' => 0.05,
            'pct_sosial' => 0.05,
            'pct_wilker' => 0.05,
            'status' => 'final',
        ]);
        $ben = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $batch = ShuPencairanBatch::create([
            'shu_periode_id' => $shu->id,
            'kode_batch' => 'SHU-2028-B01',
            'akun' => 'bank',
            'tanggal_cair' => now()->toDateString(),
            'jumlah_anggota' => 1,
            'total_nominal' => 100_000,
            'bukti_path' => 'shu/xss.html',
            'bukti_nama_asli' => 'bukti"<script>.html',
            'bukti_mime' => 'text/html',
            'dicairkan_oleh' => $ben->id,
        ]);

        $this->actingAs($ben);
        $res = $this->get(route('shu.batch.bukti', $batch->id))->assertOk();
        $this->assertSame('application/octet-stream', $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', (string) $res->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
    }

    public function test_user_nonaktif_dan_resign_diblokir_login_token_revoked_dan_web_logout(): void
    {
        Queue::fake();
        config(['auth.mode' => 'local']);

        $anggota = $this->buatAnggota('TOP-950020');
        $token = $anggota->user->createToken('mobile')->plainTextToken;

        // Resign harus mencabut token API dan nonaktifkan user
        $sekretaris = User::where('no_karyawan', 'ADM-000001')->firstOrFail();
        app(ResignService::class)->proses($anggota, 'Resign permanen', now()->toDateString(), $sekretaris);

        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $anggota->user_id]);
        $this->assertSame('nonaktif', $anggota->user->fresh()->status);

        // Login API ditolak 403
        $this->postJson('/api/v1/login', [
            'no_karyawan' => 'TOP-950020',
            'password' => 'TOP-950020',
        ])->assertForbidden();

        // Jika masih ada token lama saat akun dinonaktifkan langsung, middleware API memblokir & menghapus tokennya
        $aktifLain = $this->buatAnggota('TOP-950021');
        $tokenLain = $aktifLain->user->createToken('mobile')->plainTextToken;
        $aktifLain->user->update(['status' => 'nonaktif']);
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', "Bearer {$tokenLain}")
            ->getJson('/api/v1/me')
            ->assertForbidden();
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $aktifLain->user_id]);

        // Web request dengan user nonaktif memaksa logout + redirect ke login
        $this->app['auth']->forgetGuards();
        $this->actingAs($aktifLain->user->fresh());
        $this->get(route('portal.dashboard'))->assertRedirect(route('login'));
    }

    public function test_pengajuan_aktivasi_percepatan_pinjaman_resource_dan_dashboard_guard(): void
    {
        $ketua = User::where('no_karyawan', 'KET-000001')->firstOrFail();
        $anggotaKetua = Anggota::create([
            'user_id' => $ketua->id,
            'no_anggota' => 'ANG-KET-001',
            'no_karyawan' => $ketua->no_karyawan,
            'nama' => $ketua->name,
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Pengurus',
            'jabatan' => 'Ketua',
            'tanggal_mulai_kerja' => now()->subYears(3),
            'tanggal_jadi_anggota' => now()->subYears(3),
            'status' => 'nonaktif',
        ]);
        $aktivasi = PengajuanAktivasi::create([
            'anggota_id' => $anggotaKetua->id,
            'data_benar' => true,
            'setuju_syarat' => true,
            'versi_syarat' => 'v1',
            'status' => 'diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        // Self-approval aktivasi ditolak
        $gagalSetujui = false;
        try {
            app(PengajuanAktivasiService::class)->setujui($aktivasi, 'Setujui sendiri', $ketua->id);
        } catch (RuntimeException) {
            $gagalSetujui = true;
        }
        $this->assertTrue($gagalSetujui);

        // User tanpa role / izin pengurus ditolak 403 di GET /dashboard
        $tanpaRole = User::factory()->create(['no_karyawan' => 'NOROLE-01', 'status' => 'aktif']);
        $this->actingAs($tanpaRole);
        $this->get(route('dashboard'))->assertForbidden();

        // PinjamanResource tidak membocorkan saldo bank live ke anggota biasa, tetap beri ke bendahara
        KasKoperasi::firstOrFail()->update(['saldo_bank' => 88_000_000]);
        $member = $this->buatAnggota('TOP-950030');
        $pinjaman = Pinjaman::create([
            'anggota_id' => $member->id,
            'pengaju_user_id' => $member->user_id,
            'nominal' => 1_000_000,
            'tenor_bulan' => 3,
            'persentase_bunga' => 1.0,
            'keperluan' => 'Cek resource kas',
            'status' => 'diajukan',
            'tanggal_pengajuan' => now(),
        ]);

        $reqMember = Request::create('/api/v1/pinjaman/'.$pinjaman->id, 'GET');
        $reqMember->setUserResolver(fn () => $member->user);
        $arrMember = (new PinjamanResource($pinjaman))->toArray($reqMember);
        $this->assertArrayHasKey('kas', $arrMember);
        $this->assertNull($arrMember['kas']['saldo_sekarang']);

        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $reqBen = Request::create('/api/v1/pengurus/pinjaman', 'GET');
        $reqBen->setUserResolver(fn () => $bendahara);
        $arrBen = (new PinjamanResource($pinjaman))->toArray($reqBen);
        $this->assertSame(88_000_000.0, $arrBen['kas']['saldo_sekarang']);

        // PercepatanPinjamanService::ajukan menolak anggota nonaktif/resign_menunggu
        $member->update(['status' => 'resign_menunggu']);
        $pinjaman->update(['status' => 'aktif']);
        $gagalPercepatan = false;
        try {
            app(PercepatanPinjamanService::class)->ajukan($pinjaman, 'lunas_total', null, 'Coba saat resign menunggu');
        } catch (RuntimeException) {
            $gagalPercepatan = true;
        }
        $this->assertTrue($gagalPercepatan);
    }
}
