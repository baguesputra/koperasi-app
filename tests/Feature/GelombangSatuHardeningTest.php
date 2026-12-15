<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\JurnalKas;
use App\Models\KasKoperasi;
use App\Models\PengajuanAktivasi;
use App\Models\PengajuanPenghapusanPinjaman;
use App\Models\PengajuanTransaksiTabungan;
use App\Models\PenomoranDokumen;
use App\Models\Pinjaman;
use App\Models\RekeningTabungan;
use App\Models\SettingBunga;
use App\Models\SettingSimpanan;
use App\Models\ShuDetail;
use App\Models\ShuPeriode;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Anggota\PengajuanAktivasiService;
use App\Services\Keuangan\ShuService;
use App\Services\Persetujuan\PersetujuanHubService;
use App\Services\Pinjaman\PersetujuanPinjamanService;
use App\Services\Tabungan\TabunganTransaksiService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GelombangSatuHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            PermissionSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
        ]);

        KasKoperasi::firstOrCreate([], [
            'saldo_pinjaman' => 0,
            'saldo_dana_sosial' => 0,
            'saldo_pengembalian_simpanan' => 0,
            'saldo_simpanan' => 0,
            'saldo_bank' => 50_000_000,
            'saldo_kas_kecil' => 2_000_000,
        ]);

        SettingSimpanan::firstOrCreate(['jenis' => 'pokok'], ['label' => 'Simpanan Pokok', 'nominal' => 50_000]);
        SettingSimpanan::firstOrCreate(['jenis' => 'wajib'], ['label' => 'Simpanan Wajib', 'nominal' => 100_000]);
        SettingBunga::firstOrCreate([], ['persentase' => 1.0, 'berlaku_dari_tanggal' => now()->subYear()]);
    }

    private function buatAnggotaDenganUser(string $no, string $nama, string $status = 'aktif', ?string $role = null): Anggota
    {
        $user = User::create([
            'name' => $nama,
            'no_karyawan' => $no,
            'email' => strtolower($no).'@koperasi.test',
            'password' => Hash::make('password'),
            'harus_ganti_password' => false,
            'status' => $status === 'nonaktif' ? 'nonaktif' : 'aktif',
        ]);
        Role::firstOrCreate(['name' => 'anggota', 'guard_name' => 'web']);
        $user->assignRole('anggota');
        if ($role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            $user->assignRole($role);
        }

        return Anggota::create([
            'user_id' => $user->id,
            'no_anggota' => "ANG-{$no}",
            'no_karyawan' => $no,
            'nama' => $nama,
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Operasional',
            'jabatan' => 'Staff',
            'tanggal_mulai_kerja' => now()->subYears(2),
            'tanggal_jadi_anggota' => now()->subYear(),
            'no_hp' => '0812000'.random_int(1000, 9999),
            'status' => $status,
        ]);
    }

    public function test_idempotency_key_kadaluwarsa_tidak_memicu_duplicate_pk_saat_dipakai_ulang(): void
    {
        config(['idempotency.enabled' => true]);
        $anggota = $this->buatAnggotaDenganUser('IDEM-001', 'Anggota Idem');
        Sanctum::actingAs($anggota->user);

        $uuid = (string) Str::uuid();
        DB::table('idempotency_keys')->insert([
            'key' => $uuid,
            'user_id' => $anggota->user_id,
            'response' => json_encode(['old' => true]),
            'status_code' => 200,
            'endpoint' => 'api.pinjaman.simulasi',
            'expires_at' => now()->subMinutes(5),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->withHeaders([
            'Idempotency-Key' => $uuid,
        ])->postJson('/api/v1/pinjaman/simulasi', [
            'nominal' => 1_000_000,
            'tenor_bulan' => 3,
        ]);

        $response->assertOk()->assertHeaderMissing('X-Idempotency-Replay');

        $record = DB::table('idempotency_keys')
            ->where('key', $uuid)
            ->where('user_id', $anggota->user_id)
            ->first();

        $this->assertNotNull($record);
        $this->assertTrue(now()->lt($record->expires_at));
        $this->assertStringNotContainsString('"old":true', $record->response);
    }

    public function test_aktivasi_setujui_tidak_mencatat_jurnal_pokok_ganda_jika_simpanan_pokok_sudah_ada(): void
    {
        Queue::fake();
        $ketua = User::where('no_karyawan', 'KET-000001')->firstOrFail();
        $anggota = $this->buatAnggotaDenganUser('AKT-001', 'Calon Aktif', 'nonaktif');

        Simpanan::create([
            'anggota_id' => $anggota->id,
            'jenis' => 'pokok',
            'jumlah' => 50_000,
            'bulan_periode' => now()->format('Y-m'),
            'tanggal_input' => now(),
            'input_by' => $ketua->id,
        ]);

        $pengajuan = PengajuanAktivasi::create([
            'anggota_id' => $anggota->id,
            'status' => 'diajukan',
            'versi_syarat' => 'v1',
            'data_benar' => true,
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now(),
        ]);

        $saldoAwal = (float) KasKoperasi::firstOrFail()->saldo_bank;

        app(PengajuanAktivasiService::class)->setujui($pengajuan, 'Disetujui Ketua', $ketua->id);

        $this->assertSame('aktif', $anggota->refresh()->status);
        $this->assertSame(1, Simpanan::where('anggota_id', $anggota->id)->where('jenis', 'pokok')->count());
        $this->assertSame(0, JurnalKas::where('kategori', 'simpanan_pokok_masuk')->where('referensi_id', $anggota->id)->count());
        $this->assertEqualsWithDelta($saldoAwal, (float) KasKoperasi::firstOrFail()->saldo_bank, 0.01);
    }

    public function test_cairkan_bendahara_gagal_saldo_kurang_tidak_membakar_nomor_dokumen_dan_menghapus_bukti(): void
    {
        Storage::fake('local');
        Queue::fake();

        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $anggota = $this->buatAnggotaDenganUser('CAIR-001', 'Pemohon Gagal Saldo');

        KasKoperasi::firstOrFail()->update(['saldo_bank' => 100_000]);

        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id,
            'pengaju_user_id' => $anggota->user_id,
            'nominal' => 2_000_000,
            'nominal_diminta' => 2_000_000,
            'nominal_disetujui' => 2_000_000,
            'tenor_bulan' => 4,
            'tenor_diminta' => 4,
            'tenor_disetujui' => 4,
            'persentase_bunga' => 1.0,
            'keperluan' => 'Tes Rollback',
            'status' => 'approved_ketua',
            'tanggal_pengajuan' => now(),
        ]);

        $bukti = UploadedFile::fake()->create('bukti.pdf', 50, 'application/pdf');

        try {
            app(PersetujuanPinjamanService::class)->cairkanBendahara(
                $pinjaman,
                $bukti,
                now()->toDateString(),
                'Cairkan',
                $bendahara->id,
            );
            $this->fail('Seharusnya melempar RuntimeException karena saldo bank kurang.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Melebihi saldo bank', $e->getMessage());
        }

        $counter = PenomoranDokumen::where('jenis', 'KOP-PJM')->where('tahun', now()->year)->first();
        $this->assertTrue($counter === null || (int) $counter->terakhir === 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('approved_ketua', $pinjaman->refresh()->status);
    }

    public function test_shu_bayar_semua_dan_tolak_bayar_ganda_lolos_strict_mode(): void
    {
        Model::shouldBeStrict(true);

        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $a1 = $this->buatAnggotaDenganUser('SHUG1-01', 'Anggota SHU 1');
        $a2 = $this->buatAnggotaDenganUser('SHUG1-02', 'Anggota SHU 2');

        $periode = ShuPeriode::create([
            'tahun_buku' => now()->subYear()->year,
            'total_shu' => 2_000_000,
            'pct_cadangan' => 20,
            'pct_jasa_simpanan' => 30,
            'pct_jasa_transaksi' => 20,
            'pct_pengurus' => 10,
            'pct_pengawas' => 5,
            'pct_pendidikan' => 5,
            'pct_sosial' => 5,
            'pct_wilker' => 5,
            'status' => 'final',
            'finalized_at' => now(),
            'finalized_by' => $bendahara->id,
        ]);

        $d1 = ShuDetail::create([
            'shu_periode_id' => $periode->id,
            'anggota_id' => $a1->id,
            'simp_pokok' => 50_000,
            'simp_wajib' => 450_000,
            'modal' => 500_000,
            'transaksi' => 0,
            'shu_modal' => 500_000,
            'shu_transaksi' => 0,
            'shu_bruto' => 500_000,
            'shu_bersih' => 500_000,
            'pilihan_anggota' => 'cairkan',
            'status_bayar' => 'belum',
        ]);

        ShuDetail::create([
            'shu_periode_id' => $periode->id,
            'anggota_id' => $a2->id,
            'simp_pokok' => 50_000,
            'simp_wajib' => 450_000,
            'modal' => 500_000,
            'transaksi' => 0,
            'shu_modal' => 500_000,
            'shu_transaksi' => 0,
            'shu_bruto' => 500_000,
            'shu_bersih' => 500_000,
            'pilihan_anggota' => 'cairkan',
            'status_bayar' => 'belum',
        ]);

        $service = app(ShuService::class);
        $dibayar = $service->bayarSemua($periode, 'bank', now()->toDateString(), $bendahara->id);

        $this->assertSame(2, $dibayar);
        $this->assertSame('sudah', $d1->refresh()->status_bayar);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SHU anggota ini sudah dibayar.');
        $service->bayarDetail($d1, 'bank', now()->toDateString(), $bendahara->id);
    }

    public function test_pinjaman_index_dengan_pengajuan_penghapusan_multi_baris_lolos_strict_mode(): void
    {
        Model::shouldBeStrict(true);

        $ketua = User::where('no_karyawan', 'KET-000001')->firstOrFail();

        foreach ([1, 2] as $idx) {
            $anggota = $this->buatAnggotaDenganUser("HPS-00{$idx}", "Penghapusan {$idx}");
            $p = Pinjaman::create([
                'anggota_id' => $anggota->id,
                'pengaju_user_id' => $anggota->user_id,
                'nominal' => 1_000_000,
                'tenor_bulan' => 2,
                'persentase_bunga' => 1.0,
                'keperluan' => 'Tes',
                'status' => 'aktif',
                'tanggal_pengajuan' => now()->subMonths(3),
                'tanggal_pencairan' => now()->subMonths(3),
            ]);
            Angsuran::create([
                'pinjaman_id' => $p->id,
                'cicilan_ke' => 1,
                'nominal_pokok' => 500_000,
                'nominal_bunga' => 10_000,
                'total_bayar' => 510_000,
                'status' => 'belum_bayar',
                'tanggal_jatuh_tempo' => now()->subMonth(),
            ]);
            PengajuanPenghapusanPinjaman::create([
                'pinjaman_id' => $p->id,
                'anggota_id' => $anggota->id,
                'nomor_dokumen' => "00{$idx}/KOP-PHPS/XII/2026",
                'pengaju_user_id' => $ketua->id,
                'tanggal_pengajuan' => now(),
                'alasan' => 'Menunggak lama',
                'nominal_pinjaman' => 1_000_000,
                'total_pokok_terbayar' => 0,
                'total_bunga_terbayar' => 0,
                'sisa_cicilan' => 1,
                'sisa_pokok' => 500_000,
                'sisa_bunga' => 10_000,
                'sisa_total_tagihan' => 510_000,
                'status' => 'menunggu_pengawas',
            ]);
        }

        $this->actingAs($ketua)
            ->get(route('pinjaman.index'))
            ->assertOk();
    }

    public function test_bendahara_tabungan_index_multi_antrean_lolos_strict_mode(): void
    {
        Model::shouldBeStrict(true);

        $admin = User::where('no_karyawan', 'ADM-000001')->firstOrFail();
        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();

        foreach ([1, 2] as $idx) {
            $anggota = $this->buatAnggotaDenganUser("TBG-00{$idx}", "Penabung {$idx}");
            $rek = RekeningTabungan::create([
                'anggota_id' => $anggota->id,
                'no_rekening' => "TAB-2026-900{$idx}",
                'status' => 'aktif',
                'saldo' => 500_000,
                'suku_bunga_saat_buka' => 2.00,
                'versi_syarat' => 'v1',
                'setuju_syarat' => true,
                'tanggal_pengajuan' => now()->subMonths(2),
                'tanggal_buka' => now()->subMonths(2),
            ]);

            PengajuanTransaksiTabungan::create([
                'rekening_tabungan_id' => $rek->id,
                'anggota_id' => $anggota->id,
                'jenis' => 'setor',
                'kanal' => 'transfer',
                'nominal' => 200_000,
                'tanggal_transaksi' => now(),
                'status' => 'menunggu',
            ]);

            PengajuanTransaksiTabungan::create([
                'rekening_tabungan_id' => $rek->id,
                'anggota_id' => $anggota->id,
                'jenis' => 'tarik',
                'kanal' => 'transfer',
                'nominal' => 100_000,
                'tanggal_transaksi' => now(),
                'status' => 'approved_admin',
                'admin_oleh' => $admin->id,
                'disetujui_admin_pada' => now(),
            ]);
        }

        $this->actingAs($bendahara)
            ->get(route('bendahara.tabungan.index'))
            ->assertOk();
    }

    public function test_persetujuan_hub_notifikasi_setor_bendahara_dirutekan_ke_ketua_tanpa_n_plus_1_roles(): void
    {
        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $ketua = User::where('no_karyawan', 'KET-000001')->firstOrFail();

        $anggotaBiasa = $this->buatAnggotaDenganUser('NTF-001', 'Anggota Biasa');
        $anggotaBendahara = $this->buatAnggotaDenganUser('NTF-BEN', 'Anggota Bendahara', 'aktif', 'bendahara');

        $rekBiasa = RekeningTabungan::create([
            'anggota_id' => $anggotaBiasa->id,
            'no_rekening' => 'TAB-2026-8101',
            'status' => 'aktif',
            'saldo' => 100_000,
            'suku_bunga_saat_buka' => 2.00,
            'versi_syarat' => 'v1',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now(),
            'tanggal_buka' => now(),
        ]);

        $rekBendahara = RekeningTabungan::create([
            'anggota_id' => $anggotaBendahara->id,
            'no_rekening' => 'TAB-2026-8102',
            'status' => 'aktif',
            'saldo' => 100_000,
            'suku_bunga_saat_buka' => 2.00,
            'versi_syarat' => 'v1',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now(),
            'tanggal_buka' => now(),
        ]);

        PengajuanTransaksiTabungan::create([
            'rekening_tabungan_id' => $rekBiasa->id,
            'anggota_id' => $anggotaBiasa->id,
            'jenis' => 'setor',
            'kanal' => 'transfer',
            'nominal' => 150_000,
            'tanggal_transaksi' => now(),
            'status' => 'menunggu',
        ]);

        PengajuanTransaksiTabungan::create([
            'rekening_tabungan_id' => $rekBendahara->id,
            'anggota_id' => $anggotaBendahara->id,
            'jenis' => 'setor',
            'kanal' => 'transfer',
            'nominal' => 250_000,
            'tanggal_transaksi' => now(),
            'status' => 'menunggu',
        ]);

        $hub = app(PersetujuanHubService::class);
        app()->instance('request', Request::create('/persetujuan'));
        $notifBendahara = $hub->ringkasanNotifikasi($bendahara, $bendahara->getAllPermissions()->pluck('name'));
        app()->instance('request', Request::create('/persetujuan'));
        $notifKetua = $hub->ringkasanNotifikasi($ketua, $ketua->getAllPermissions()->pluck('name'));

        $this->assertSame(1, $notifBendahara['menunggu_tabungan_bendahara']);
        $this->assertSame(1, $notifKetua['menunggu_tabungan_ketua']);
    }

    public function test_batalkan_transaksi_tabungan_membalik_transaksi_dan_jurnal_kas_tanpa_deadlock(): void
    {
        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $anggota = $this->buatAnggotaDenganUser('BTB-001', 'Anggota Storno');

        $rek = RekeningTabungan::create([
            'anggota_id' => $anggota->id,
            'no_rekening' => 'TAB-2026-7701',
            'status' => 'aktif',
            'saldo' => 500_000,
            'suku_bunga_saat_buka' => 2.00,
            'versi_syarat' => 'v1',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now(),
            'tanggal_buka' => now(),
        ]);

        $trx = app(TabunganTransaksiService::class)->catatSetorTunai(
            $rek,
            250_000,
            'bank',
            now()->toDateString(),
            'Setor awal',
            null,
            $bendahara->id,
        );

        $saldoSetelahSetor = (float) KasKoperasi::firstOrFail()->saldo_bank;

        $koreksi = app(TabunganTransaksiService::class)->batalkanTransaksi(
            $trx,
            'Salah nominal setoran',
            $bendahara->id,
        );

        $this->assertSame('koreksi_keluar', $koreksi->jenis);
        $this->assertEqualsWithDelta(500_000, (float) $rek->refresh()->saldo, 0.01);
        $this->assertNotNull($trx->refresh()->dibatalkan_pada);
        $this->assertNotNull($koreksi->jurnal_kas_id);
        $this->assertEqualsWithDelta($saldoSetelahSetor - 250_000, (float) KasKoperasi::firstOrFail()->saldo_bank, 0.01);
    }

    public function test_command_backfill_nomor_dokumen_mengisi_semua_pinjaman_tanpa_terlewati(): void
    {
        $anggota = $this->buatAnggotaDenganUser('BF-001', 'Anggota Backfill');

        foreach ([1, 2, 3] as $i) {
            Pinjaman::create([
                'anggota_id' => $anggota->id,
                'pengaju_user_id' => $anggota->user_id,
                'nominal' => 1_000_000,
                'tenor_bulan' => 2,
                'persentase_bunga' => 1.0,
                'keperluan' => "Pinjaman {$i}",
                'status' => 'lunas',
                'tanggal_pengajuan' => now()->subDays(10 - $i),
                'tanggal_pencairan' => now()->subDays(10 - $i),
                'nomor_dokumen' => null,
            ]);
        }

        $this->artisan('dokumen:backfill-nomor')->assertExitCode(0);

        $this->assertSame(0, Pinjaman::whereNull('nomor_dokumen')->whereIn('status', ['aktif', 'lunas'])->count());
        $this->assertSame(3, Pinjaman::where('anggota_id', $anggota->id)->whereNotNull('nomor_dokumen')->count());
    }

    public function test_generate_no_anggota_berurutan_dan_menghormati_data_eksisting(): void
    {
        $tahun = now()->year;
        $this->buatAnggotaDenganUser('SEQ-000', 'Manual Eksisting', 'aktif');
        Anggota::where('no_karyawan', 'SEQ-000')->update(['no_anggota' => "ANG-{$tahun}-0007"]);

        $no1 = Anggota::generateNoAnggota();
        $no2 = Anggota::generateNoAnggota();

        $this->assertSame("ANG-{$tahun}-0008", $no1);
        $this->assertSame("ANG-{$tahun}-0009", $no2);
    }
}
