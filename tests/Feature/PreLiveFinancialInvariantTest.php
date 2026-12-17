<?php

namespace Tests\Feature;

use App\Laporan\LaporanRegistry;
use App\Models\Anggota;
use App\Models\JurnalKas;
use App\Models\KasKoperasi;
use App\Models\Pinjaman;
use App\Models\RekeningAnggota;
use App\Models\SettingTabungan;
use App\Models\ShuDetail;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Anggota\ResignService;
use App\Services\Keuangan\ShuService;
use App\Services\Pinjaman\KonfirmasiAngsuranService;
use App\Services\Pinjaman\PengajuanPinjamanService;
use App\Services\Pinjaman\PercepatanPinjamanService;
use App\Services\Pinjaman\PersetujuanPinjamanService;
use App\Services\Simpanan\KonfirmasiSimpananService;
use App\Services\Tabungan\TabunganRekeningService;
use App\Services\Tabungan\TabunganTransaksiService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingBungaSeeder;
use Database\Seeders\SettingLimitPinjamanSeeder;
use Database\Seeders\SettingSimpananSeeder;
use Database\Seeders\SettingTabunganSeeder;
use Database\Seeders\TabelTenorSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PreLiveFinancialInvariantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();

        $this->seed([
            PermissionSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
            TabelTenorSeeder::class,
            SettingBungaSeeder::class,
            SettingLimitPinjamanSeeder::class,
            SettingSimpananSeeder::class,
            SettingTabunganSeeder::class,
        ]);

        KasKoperasi::create([
            'saldo_pinjaman' => 0,
            'saldo_dana_sosial' => 0,
            'saldo_pengembalian_simpanan' => 0,
            'saldo_simpanan' => 0,
            'saldo_bank' => 50_000_000,
            'saldo_kas_kecil' => 5_000_000,
        ]);

        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $hariIni = now()->toDateString();

        JurnalKas::create([
            'tipe' => 'masuk',
            'kategori' => 'topup_bulanan',
            'sumber_topup' => 'modal',
            'kantong' => 'bank',
            'jumlah' => 50_000_000,
            'saldo_setelah' => 50_000_000,
            'keterangan' => 'Modal awal bank uji invarian',
            'tanggal' => $hariIni,
            'created_by' => $bendahara->id,
        ]);

        JurnalKas::create([
            'tipe' => 'masuk',
            'kategori' => 'sisih_kas_kecil',
            'kantong' => 'kas_kecil',
            'jumlah' => 5_000_000,
            'saldo_setelah' => 5_000_000,
            'keterangan' => 'Modal awal kas kecil uji invarian',
            'tanggal' => $hariIni,
            'created_by' => $bendahara->id,
        ]);

        config([
            'koperasi.modal_tetap' => 55_000_000,
            'koperasi.laba_ditahan_historis' => 0,
            'koperasi.simpanan_terlambat_mulai' => now()->format('Y-m'),
        ]);
    }

    private function buatAnggotaAktif(string $kode, string $nama): Anggota
    {
        $user = User::factory()->create([
            'no_karyawan' => $kode,
            'name' => $nama,
            'status' => 'aktif',
            'harus_ganti_password' => false,
        ]);
        Role::firstOrCreate(['name' => 'anggota', 'guard_name' => 'web']);
        $user->assignRole('anggota');

        $anggota = Anggota::create([
            'user_id' => $user->id,
            'no_anggota' => "ANG-{$kode}",
            'no_karyawan' => $kode,
            'nama' => $nama,
            'cabang' => 'Banjarmasin',
            'unit_bisnis' => 'Operasional',
            'jabatan' => 'Staff',
            'tanggal_mulai_kerja' => now()->subYears(3),
            'tanggal_jadi_anggota' => now()->subYears(2),
            'no_hp' => '08123456789',
            'status' => 'aktif',
        ]);

        RekeningAnggota::create([
            'anggota_id' => $anggota->id,
            'nama_bank' => 'BCA',
            'no_rekening' => '1234567890',
            'atas_nama' => $nama,
            'is_default' => true,
        ]);

        return $anggota;
    }

    private function assertKasDanNeracaSeimbang(string $tahap): void
    {
        $exitCode = Artisan::call('kas:rekonsiliasi');
        $this->assertSame(0, $exitCode, "kas:rekonsiliasi gagal pada tahap: {$tahap}\n".Artisan::output());

        $neraca = LaporanRegistry::ambil('neraca')['data'](request()->merge(['tanggal' => now()->toDateString()]));
        $selisihRow = collect($neraca['ringkasan'])->firstWhere(fn ($r) => str_contains((string) $r[0], 'Selisih'));

        $this->assertTrue(
            (bool) ($neraca['skontro']['seimbang'] ?? false),
            "Neraca tidak seimbang pada tahap '{$tahap}': selisih = ".($selisihRow[1] ?? '?')
        );
    }

    public function test_siklus_keuangan_lengkap_menjaga_rekonsiliasi_kas_dan_neraca_nol_selisih(): void
    {
        $sekretaris = User::where('no_karyawan', 'ADM-000001')->firstOrFail();
        $bendahara = User::where('no_karyawan', 'BEN-000001')->firstOrFail();
        $ketua = User::where('no_karyawan', 'KET-000001')->firstOrFail();

        $a1 = $this->buatAnggotaAktif('INV-001', 'Budi Santoso');
        $a2 = $this->buatAnggotaAktif('INV-002', 'Sari Rahayu');
        $this->assertKasDanNeracaSeimbang('inisial');

        // 1. Konfirmasi simpanan wajib + dana sosial bulan berjalan via KonfirmasiSimpananService
        $simpananSvc = app(KonfirmasiSimpananService::class);
        $simpananSvc->konfirmasiMassal([$a1->id, $a2->id], now()->format('Y-m'), $bendahara->id);
        $this->assertKasDanNeracaSeimbang('simpanan_wajib');

        // 2. Pinjaman full lifecycle: Ajukan -> Sekretaris -> Bendahara -> Ketua -> Cairkan
        $pinjaman = app(PengajuanPinjamanService::class)->ajukan(
            $a1->user,
            3_000_000,
            3,
            'Keperluan uji invarian akuntansi',
            ['mode' => 'tersimpan', 'rekening_id' => $a1->rekening()->first()->id],
            ['persetujuan' => true, 'ip' => '127.0.0.1', 'user_agent' => 'PHPUnit']
        );

        $persetujuan = app(PersetujuanPinjamanService::class);
        $this->actingAs($sekretaris);
        $persetujuan->approveAdmin($pinjaman, 'Lolos administrasi');
        $this->actingAs($bendahara);
        $persetujuan->approveBendahara($pinjaman->refresh(), 'Dana tersedia');
        $this->actingAs($ketua);
        $persetujuan->approveKetua($pinjaman->refresh(), 'Disetujui Ketua');
        $this->actingAs($bendahara);
        $persetujuan->cairkanBendahara(
            $pinjaman->refresh(),
            UploadedFile::fake()->image('cair.jpg'),
            now()->toDateString(),
            'Transfer dicairkan',
            $bendahara->id
        );
        $this->assertKasDanNeracaSeimbang('pinjaman_cair');

        // 3. Konfirmasi angsuran ke-1
        $angsuran1 = $pinjaman->angsuran()->orderBy('cicilan_ke')->firstOrFail();
        $angsuran1->update(['tanggal_jatuh_tempo' => now()->toDateString()]);
        app(KonfirmasiAngsuranService::class)->konfirmasiMassal(['n-'.$angsuran1->id], $bendahara->id);
        $this->assertKasDanNeracaSeimbang('angsuran_ke_1');

        // 4. Percepatan lunas total -> approve Bendahara & Ketua -> lunasi tagihan percepatan
        $percepatanSvc = app(PercepatanPinjamanService::class);
        $pengajuanPercepatan = $percepatanSvc->ajukan($pinjaman->refresh(), 'lunas_total', null, 'Lunas dipercepat');
        $this->actingAs($bendahara);
        $percepatanSvc->approveBendahara($pengajuanPercepatan, 'Disetujui Bendahara', $bendahara->id);
        $this->actingAs($ketua);
        $percepatanSvc->approveKetua($pengajuanPercepatan->refresh(), 'Disetujui Ketua', 'bulan_ini', $ketua->id);
        $this->actingAs($bendahara);

        $angsuranPercepatan = $pengajuanPercepatan->angsuranBaru()->orderBy('cicilan_ke')->firstOrFail();
        $angsuranPercepatan->update(['tanggal_jatuh_tempo' => now()->toDateString()]);
        app(KonfirmasiAngsuranService::class)->konfirmasiMassal(['p-'.$angsuranPercepatan->id], $bendahara->id);
        $this->assertSame('lunas', $pinjaman->refresh()->status);
        $this->assertKasDanNeracaSeimbang('percepatan_lunas');

        // 5. Tabungan: buka -> approve 3 tahap -> setor tunai -> tarik -> storno setoran
        SettingTabungan::current()->update(['masa_tunggu_tarik_bulan' => 0]);
        $rekSvc = app(TabunganRekeningService::class);
        $tabSvc = app(TabunganTransaksiService::class);
        $rek = $rekSvc->ajukanBuka($a1, true, $a1->user_id);
        $rekSvc->approveAdminBuka($rek, 'OK', $sekretaris->id);
        $rekSvc->approveBendaharaBuka($rek->refresh(), 'OK', $bendahara->id);
        $rekSvc->approveKetuaBuka($rek->refresh(), 'OK', $ketua->id);

        $trxSetor1 = $tabSvc->catatSetorTunai($rek->refresh(), 500_000, 'bank', now()->toDateString(), 'Setoran awal', null, $bendahara->id);
        $trxSetor2 = $tabSvc->catatSetorTunai($rek->refresh(), 200_000, 'kas_kecil', now()->toDateString(), 'Setoran kas kecil', null, $bendahara->id);
        $this->assertKasDanNeracaSeimbang('tabungan_setor');

        $tarik = $tabSvc->ajukanTarik($rek->refresh(), 100_000, 'tunai', null, false, 'Tarik tunai', $a1->user_id);
        $tabSvc->approveAdminTarik($tarik, 'Verifikasi tarik', $sekretaris->id);
        $tabSvc->approveBendaharaTarik($tarik->refresh(), 'Siap tarik', $bendahara->id);
        $tabSvc->approveKetuaTarik($tarik->refresh(), 'ACC tarik', $ketua->id);
        $tabSvc->cairkanTarik($tarik->refresh(), 'kas_kecil', null, 'Dibayar tunai', $bendahara->id, now()->toDateString());
        $this->assertKasDanNeracaSeimbang('tabungan_tarik');

        $tabSvc->batalkanTransaksi($trxSetor2, 'Storno salah input setor', $bendahara->id);
        $this->assertKasDanNeracaSeimbang('tabungan_storno');

        // 6. Resign anggota a2 (dengan saldo simpanan) + pencairan oleh Bendahara
        $resignSvc = app(ResignService::class);
        $resignSvc->proses($a2, 'Resign akhir kontrak', now()->toDateString(), $sekretaris);
        $this->assertKasDanNeracaSeimbang('resign_tahap_1');

        $resignSvc->cairkanBendahara(
            $a2->refresh(),
            UploadedFile::fake()->image('bukti-resign.jpg'),
            now()->toDateString(),
            'bank',
            'Transfer pengembalian resign',
            $bendahara->id
        );
        $this->assertKasDanNeracaSeimbang('resign_dicairkan');

        // 7. SHU tahun lalu: buat -> hitung -> ajukan -> finalisasi -> pilih tabungkan & cairkanBatch -> verifikasi
        $a3 = $this->buatAnggotaAktif('INV-003', 'Citra Dewi');
        $tahunLalu = now()->subYear()->year;
        Simpanan::create([
            'anggota_id' => $a1->id,
            'jenis' => 'pokok',
            'jumlah' => 50_000,
            'bulan_periode' => "{$tahunLalu}-01",
            'tanggal_input' => "{$tahunLalu}-01-10",
            'input_by' => $bendahara->id,
        ]);
        Simpanan::create([
            'anggota_id' => $a3->id,
            'jenis' => 'pokok',
            'jumlah' => 50_000,
            'bulan_periode' => "{$tahunLalu}-01",
            'tanggal_input' => "{$tahunLalu}-01-10",
            'input_by' => $bendahara->id,
        ]);

        $shuSvc = app(ShuService::class);
        $periode = $shuSvc->buatPeriode($tahunLalu, null, 1_000_000, $bendahara->id);
        $shuSvc->hitung($periode, $bendahara->id);
        $shuSvc->ajukan($periode, $bendahara->id);
        $shuSvc->finalisasi($periode->refresh(), $bendahara->id);

        $detailA1 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a1->id)->first();
        if ($detailA1 && (float) $detailA1->shu_bersih > 0) {
            $shuSvc->pilihPenyaluranAnggota($detailA1, $a1, 'tabungkan', null, $a1->user_id);
        }

        $detailA3 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a3->id)->first();
        if ($detailA3 && (float) $detailA3->shu_bersih > 0) {
            $rekA3 = $a3->rekening()->firstOrFail();
            $shuSvc->pilihPenyaluranAnggota($detailA3, $a3, 'cairkan', ['mode' => 'tersimpan', 'rekening_id' => $rekA3->id], $a3->user_id);
            $shuSvc->cairkanBatch(
                $periode->refresh(),
                [$detailA3->id],
                'bank',
                now()->toDateString(),
                UploadedFile::fake()->image('shu-batch.jpg'),
                'Batch E2E invariant',
                $bendahara->id
            );
        }

        // Rekonsiliasi kas wajib tepat 0 selisih sepanjang seluruh siklus
        $this->assertSame(0, Artisan::call('kas:rekonsiliasi'));
    }
}
