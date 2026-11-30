<?php

namespace Tests\Feature;

use App\Laporan\LaporanRegistry;
use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\JurnalKas;
use App\Models\KasKoperasi;
use App\Models\Pinjaman;
use App\Models\RekeningAnggota;
use App\Models\RekeningTabungan;
use App\Models\ShuDetail;
use App\Models\ShuPencairanBatch;
use App\Models\Simpanan;
use App\Models\TabunganTransaksi;
use App\Models\User;
use App\Services\Keuangan\ShuService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ShuPenyaluranTest extends TestCase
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
        KasKoperasi::create([
            'saldo_pinjaman' => 0,
            'saldo_dana_sosial' => 0,
            'saldo_pengembalian_simpanan' => 0,
            'saldo_simpanan' => 0,
            'saldo_bank' => 50_000_000,
            'saldo_kas_kecil' => 2_000_000,
        ]);
    }

    private function bendahara(): User
    {
        return User::where('no_karyawan', 'BEN-000001')->firstOrFail();
    }

    private function buatAnggotaDenganUser(string $no, string $nama, ?string $pin = null): Anggota
    {
        $user = User::create([
            'name' => $nama,
            'no_karyawan' => $no,
            'email' => strtolower($no).'@koperasi.test',
            'password' => Hash::make('password'),
            'pin' => $pin,
            'harus_ganti_password' => false,
            'status' => 'aktif',
        ]);
        Role::firstOrCreate(['name' => 'anggota', 'guard_name' => 'web']);
        $user->assignRole('anggota');

        return Anggota::create([
            'user_id' => $user->id,
            'no_anggota' => "ANG-{$no}",
            'no_karyawan' => $no,
            'nama' => $nama,
            'cabang' => 'Duta Mall',
            'unit_bisnis' => 'Operasional',
            'jabatan' => 'Staff',
            'tanggal_mulai_kerja' => now()->subYears(2),
            'tanggal_jadi_anggota' => now()->subYears(2),
            'no_hp' => '08123456789',
            'status' => 'aktif',
        ]);
    }

    private function buatPeriodeShuDenganAnggota(array $anggotaList, int $tahun, float $totalShu = 10_000_000, bool $final = true, ?string $batasPilihan = null): array
    {
        $bendahara = $this->bendahara();
        foreach ($anggotaList as $anggota) {
            Simpanan::create([
                'anggota_id' => $anggota->id,
                'jenis' => 'pokok',
                'jumlah' => 50_000,
                'bulan_periode' => "{$tahun}-01",
                'tanggal_input' => "{$tahun}-01-15",
                'input_by' => $bendahara->id,
            ]);
            Simpanan::create([
                'anggota_id' => $anggota->id,
                'jenis' => 'wajib',
                'jumlah' => 450_000,
                'bulan_periode' => "{$tahun}-06",
                'tanggal_input' => "{$tahun}-06-15",
                'input_by' => $bendahara->id,
            ]);
        }

        $service = app(ShuService::class);
        $periode = $service->buatPeriode($tahun, null, $totalShu, $bendahara->id);
        $service->hitung($periode, $bendahara->id);
        if ($final) {
            $service->ajukan($periode, $bendahara->id);
            $service->finalisasi($periode->refresh(), $bendahara->id, $batasPilihan);
        }

        return [$periode->refresh(), $service];
    }

    public function test_dashboard_anggota_hanya_menampilkan_pemberitahuan_shu_saat_final(): void
    {
        $tahun = now()->subYear()->year;
        $a1 = $this->buatAnggotaDenganUser('SHU-001', 'Budi Santoso');

        [$periode] = $this->buatPeriodeShuDenganAnggota([$a1], $tahun, final: false);

        $this->actingAs($a1->user);
        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('shuAnggota', null));

        $service = app(ShuService::class);
        $bendahara = $this->bendahara();
        $service->ajukan($periode, $bendahara->id);
        $service->finalisasi($periode->refresh(), $bendahara->id, now()->addDays(7)->toDateString());

        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('shuAnggota.tahun_buku', $tahun)
                ->where('shuAnggota.pilihan_anggota', 'belum')
                ->where('shuAnggota.status_bayar', 'belum'));
    }

    public function test_pilihan_tabungkan_validasi_rekening_aktif_lalu_kredit_otomatis_tanpa_wa(): void
    {
        Queue::fake();
        $tahun = now()->subYear()->year;
        $a1 = $this->buatAnggotaDenganUser('SHU-002', 'Sari Puspita', '123456');

        [$periode] = $this->buatPeriodeShuDenganAnggota([$a1], $tahun);
        $detail = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a1->id)->firstOrFail();

        $this->actingAs($a1->user);

        // Belum punya rekening tabungan aktif → harus ditolak
        $this->post(route('portal.shu.pilih', $detail), [
            'pilihan' => 'tabungkan',
            'pin' => '123456',
        ])->assertSessionHasErrors('shu');

        $this->assertSame('belum', $detail->refresh()->pilihan_anggota);

        // Buat rekening tabungan aktif
        $rekTab = RekeningTabungan::create([
            'anggota_id' => $a1->id,
            'no_rekening' => 'TAB-2026-0099',
            'status' => 'aktif',
            'saldo' => 500_000,
            'suku_bunga_saat_buka' => 2.00,
            'versi_syarat' => 'v1.0',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now()->subDays(10),
            'tanggal_buka' => now()->subDays(5),
        ]);

        $bankSebelum = (float) KasKoperasi::first()->saldo_bank;

        $this->post(route('portal.shu.pilih', $detail), [
            'pilihan' => 'tabungkan',
            'pin' => '123456',
        ])->assertSessionHasNoErrors();

        $detail->refresh();
        $rekTab->refresh();

        $this->assertSame('tabungkan', $detail->pilihan_anggota);
        $this->assertSame('sudah', $detail->status_bayar);
        $this->assertSame('tabungan', $detail->metode_penyaluran);
        $this->assertNotNull($detail->tabungan_transaksi_id);
        $this->assertEquals(500_000 + (float) $detail->shu_bersih, (float) $rekTab->saldo);

        $trx = TabunganTransaksi::findOrFail($detail->tabungan_transaksi_id);
        $this->assertSame('setor', $trx->jenis);
        $this->assertSame('shu', $trx->kanal);
        $this->assertNull($trx->jurnal_kas_id);

        // Saldo bank fisik tidak boleh berkurang ketika ditabungkan
        $this->assertEquals($bankSebelum, (float) KasKoperasi::first()->saldo_bank);
        Queue::assertNothingPushed();
    }

    public function test_pilihan_cairkan_wajib_rekening_dan_simpan_rekening_baru(): void
    {
        Queue::fake();
        $tahun = now()->subYear()->year;
        $a1 = $this->buatAnggotaDenganUser('SHU-003', 'Dedi Kurniawan');

        [$periode] = $this->buatPeriodeShuDenganAnggota([$a1], $tahun);
        $detail = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a1->id)->firstOrFail();

        $this->actingAs($a1->user);

        // Tanpa data rekening → validasi gagal
        $this->post(route('portal.shu.pilih', $detail), [
            'pilihan' => 'cairkan',
        ])->assertSessionHasErrors('rekening_mode');

        // Isi rekening baru langsung → tersimpan ke rekening_anggota & snapshot shu_detail
        $this->post(route('portal.shu.pilih', $detail), [
            'pilihan' => 'cairkan',
            'rekening_mode' => 'baru',
            'nama_bank' => 'BCA',
            'no_rekening' => '001234567890',
            'atas_nama' => 'Dedi Kurniawan',
        ])->assertSessionHasNoErrors();

        $detail->refresh();
        $this->assertSame('cairkan', $detail->pilihan_anggota);
        $this->assertSame('belum', $detail->status_bayar);
        $this->assertSame('BCA', $detail->rekening_bank);
        $this->assertSame('001234567890', $detail->rekening_nomor);
        $this->assertSame('Dedi Kurniawan', $detail->rekening_atas_nama);

        $this->assertDatabaseHas('rekening_anggota', [
            'anggota_id' => $a1->id,
            'nama_bank' => 'BCA',
            'no_rekening' => '001234567890',
            'is_default' => true,
        ]);
        Queue::assertNothingPushed();
    }

    public function test_lewat_batas_pilihan_otomatis_menetapkan_cairkan_dengan_rekening_default(): void
    {
        $tahun = now()->subYear()->year;
        $a1 = $this->buatAnggotaDenganUser('SHU-004', 'Rina Hartati');
        $a2 = $this->buatAnggotaDenganUser('SHU-005', 'Tono Wijaya');

        RekeningAnggota::create([
            'anggota_id' => $a1->id,
            'nama_bank' => 'Mandiri',
            'no_rekening' => '1400099887766',
            'atas_nama' => 'Rina Hartati',
            'is_default' => true,
        ]);

        [$periode] = $this->buatPeriodeShuDenganAnggota(
            [$a1, $a2],
            $tahun,
            batasPilihan: now()->subDay()->toDateString(),
        );

        // Mengakses halaman SHU pengurus memicu terapkanDefaultLewatBatas otomatis
        $this->actingAs($this->bendahara());
        $this->get(route('shu.show', $periode))->assertOk();

        $d1 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a1->id)->firstOrFail();
        $d2 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a2->id)->firstOrFail();

        $this->assertSame('cairkan', $d1->pilihan_anggota);
        $this->assertTrue($d1->pilihan_otomatis);
        $this->assertSame('Mandiri', $d1->rekening_bank);
        $this->assertSame('1400099887766', $d1->rekening_nomor);

        $this->assertSame('cairkan', $d2->pilihan_anggota);
        $this->assertTrue($d2->pilihan_otomatis);
        $this->assertNull($d2->rekening_nomor);
    }

    public function test_pencairan_batch_bendahara_export_excel_bukti_dan_neraca_seimbang(): void
    {
        Storage::fake('local');
        Queue::fake();

        $tahunLalu = now()->subYear()->year;
        $a1 = $this->buatAnggotaDenganUser('SHU-006', 'Agus Pratama');
        $a2 = $this->buatAnggotaDenganUser('SHU-007', 'Dewi Lestari');
        $a3 = $this->buatAnggotaDenganUser('SHU-008', 'Hendra Gunawan');

        RekeningAnggota::create([
            'anggota_id' => $a1->id,
            'nama_bank' => 'BCA',
            'no_rekening' => '009988776655',
            'atas_nama' => 'Agus Pratama',
            'is_default' => true,
        ]);
        RekeningAnggota::create([
            'anggota_id' => $a2->id,
            'nama_bank' => 'BRI',
            'no_rekening' => '012301000456789',
            'atas_nama' => 'Dewi Lestari',
            'is_default' => true,
        ]);
        $rekTab3 = RekeningTabungan::create([
            'anggota_id' => $a3->id,
            'no_rekening' => 'TAB-2026-0101',
            'status' => 'aktif',
            'saldo' => 100_000,
            'suku_bunga_saat_buka' => 2.00,
            'versi_syarat' => 'v1.0',
            'setuju_syarat' => true,
            'tanggal_pengajuan' => now()->subMonths(2),
            'tanggal_buka' => now()->subMonths(2),
        ]);

        // Set modal + topup kas historis supaya Neraca seimbang persis sebelum/selama/sesudah SHU
        $bendahara = $this->bendahara();
        $hariIni = now()->format('Y-m-d');

        JurnalKas::create([
            'tipe' => 'masuk',
            'kategori' => 'topup_bulanan',
            'sumber_topup' => 'modal',
            'kantong' => 'bank',
            'jumlah' => 20_000_000,
            'saldo_setelah' => 20_000_000,
            'keterangan' => 'Saldo awal kas koperasi',
            'tanggal' => $hariIni,
            'created_by' => $bendahara->id,
        ]);

        // Setoran awal tabungan a3 ke kas agar seimbang
        JurnalKas::create([
            'tipe' => 'masuk',
            'kategori' => 'setor_tabungan',
            'kantong' => 'tabungan',
            'jumlah' => 100_000,
            'saldo_setelah' => 20_100_000,
            'keterangan' => 'Setoran awal tabungan Dewi/Hendra',
            'tanggal' => $hariIni,
            'created_by' => $bendahara->id,
        ]);
        TabunganTransaksi::create([
            'rekening_tabungan_id' => $rekTab3->id,
            'anggota_id' => $a3->id,
            'no_bukti' => 'JKM-INIT-1',
            'jenis' => 'setor',
            'kanal' => 'transfer',
            'nominal' => 100_000,
            'saldo_sebelum' => 0,
            'saldo_sesudah' => 100_000,
            'tanggal' => $hariIni,
            'keterangan' => 'Saldo awal tabungan',
            'created_by' => $bendahara->id,
        ]);
        KasKoperasi::firstOrFail()->update(['saldo_bank' => 20_100_000]);

        [$periode, $service] = $this->buatPeriodeShuDenganAnggota([$a1, $a2, $a3], $tahunLalu, totalShu: 3_000_000, final: false);

        // Tambah pinjaman cair tahun lalu pada a1 agar pool jasa transaksi (40% = 1,2jt) tersalurkan penuh,
        // lalu hitung ulang + ajukan + finalisasi.
        $pinjamanLunas = Pinjaman::create([
            'anggota_id' => $a1->id,
            'pengaju_user_id' => $a1->user_id,
            'nominal' => 1_000_000,
            'tenor_bulan' => 5,
            'keperluan' => 'Modal kerja',
            'persentase_bunga' => 1,
            'status' => 'lunas',
            'tanggal_pengajuan' => "{$tahunLalu}-02-01",
            'tanggal_pencairan' => "{$tahunLalu}-02-05",
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjamanLunas->id,
            'cicilan_ke' => 1,
            'nominal_pokok' => 1_000_000,
            'nominal_bunga' => 0,
            'total_bayar' => 1_000_000,
            'tanggal_jatuh_tempo' => "{$tahunLalu}-03-01",
            'tanggal_konfirmasi_bayar' => "{$tahunLalu}-03-01",
            'status' => 'lunas',
        ]);
        $service->hitung($periode, $bendahara->id);
        $service->ajukan($periode, $bendahara->id);
        $service->finalisasi($periode->refresh(), $bendahara->id);

        // Total Aktiva: Bank 20.100.000.
        // Pasiva: Tabungan 100rb + Hutang SHU 1.800.000 (20%+40% dari 3jt) + Simpanan Pokok+Wajib 1.500.000
        // + Modal Tetap 15.000.000 + Dana Cadangan Ditahan (1.100.000 + sisa tak dibagi 600.000) = 20.100.000.
        config([
            'koperasi.modal_tetap' => 15_000_000,
            'koperasi.laba_ditahan_historis' => 1_100_000,
        ]);

        // 1. Neraca sebelum penyaluran harus seimbang
        $neracaAwal = LaporanRegistry::ambil('neraca')['data'](request()->merge(['tanggal' => $hariIni]));
        $this->assertTrue($neracaAwal['skontro']['seimbang'], 'Neraca awal harus seimbang');

        // 2. Anggota 1 & 2 pilih Cairkan; Anggota 3 pilih Tabungkan
        $d1 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a1->id)->firstOrFail();
        $d2 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a2->id)->firstOrFail();
        $d3 = ShuDetail::where('shu_periode_id', $periode->id)->where('anggota_id', $a3->id)->firstOrFail();

        $this->actingAs($a1->user)->post(route('portal.shu.pilih', $d1), [
            'pilihan' => 'cairkan',
            'rekening_mode' => 'tersimpan',
            'rekening_id' => RekeningAnggota::where('anggota_id', $a1->id)->value('id'),
        ])->assertSessionHasNoErrors();

        $this->actingAs($a2->user)->post(route('portal.shu.pilih', $d2), [
            'pilihan' => 'cairkan',
            'rekening_mode' => 'tersimpan',
            'rekening_id' => RekeningAnggota::where('anggota_id', $a2->id)->value('id'),
        ])->assertSessionHasNoErrors();

        $this->actingAs($a3->user)->post(route('portal.shu.pilih', $d3), [
            'pilihan' => 'tabungkan',
        ])->assertSessionHasNoErrors();

        // Neraca setelah Anggota 3 ditabungkan harus tetap seimbang (Tabungan naik 600rb, Hutang turun 600rb)
        $neracaSetelahTabung = LaporanRegistry::ambil('neraca')['data'](request()->merge(['tanggal' => $hariIni]));
        $this->assertTrue($neracaSetelahTabung['skontro']['seimbang'], 'Neraca setelah tabungkan SHU harus seimbang');

        // 3. Shortcut muncul di Pusat Persetujuan untuk Bendahara
        $this->actingAs($bendahara);
        $this->get(route('persetujuan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('inbox.shuSiapCair.periode_id', $periode->id)
                ->where('inbox.shuSiapCair.jumlah_siap', 2));

        // 4. Export Excel Transfer menjaga angka nol di awal No. Rekening
        $resExcel = $this->get(route('shu.export-transfer', ['shu' => $periode->id, 'status_pilihan' => 'siap_dicairkan']));
        $resExcel->assertOk();
        $spreadsheet = (new Xlsx)->load($resExcel->getFile()->getPathname());
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('009988776655', (string) $sheet->getCell('F2')->getValue());

        // 5. Bendahara cairkan Gelombang 1 untuk Anggota 1 & 2 dengan 1 bukti kolektif
        $bukti = UploadedFile::fake()->image('bukti-transfer-shu-b1.jpg');
        $jurnalSebelum = JurnalKas::count();

        $this->post(route('shu.cairkan-batch', $periode), [
            'detail_ids' => [$d1->id, $d2->id],
            'akun' => 'bank',
            'tanggal' => $hariIni,
            'bukti' => $bukti,
            'catatan' => 'Transfer gelombang 1',
        ])->assertSessionHasNoErrors();

        $batch = ShuPencairanBatch::where('shu_periode_id', $periode->id)->sole();
        $this->assertSame("SHU-{$tahunLalu}-B01", $batch->kode_batch);
        $this->assertSame(2, $batch->jumlah_anggota);
        $this->assertEquals((float) $d1->shu_bersih + (float) $d2->shu_bersih, (float) $batch->total_nominal);
        $this->assertNotNull($batch->bukti_path);
        Storage::disk('local')->assertExists($batch->bukti_path);

        // Hanya 1 baris JurnalKas kolektif tercipta untuk 2 anggota
        $this->assertSame($jurnalSebelum + 1, JurnalKas::count());

        $this->get(route('shu.batch.bukti', $batch))->assertOk();

        // 6. Neraca setelah pencairan gelombang harus tetap seimbang (Bank turun 1,2jt, Hutang jadi 0)
        $neracaAkhir = LaporanRegistry::ambil('neraca')['data'](request()->merge(['tanggal' => $hariIni]));
        $this->assertTrue($neracaAkhir['skontro']['seimbang'], 'Neraca setelah pencairan gelombang SHU harus seimbang');
        $this->assertEquals(0, collect($neracaAkhir['rows'])->firstWhere(fn ($r) => $r[0] === 'Hutang')[1]);
        Queue::assertNothingPushed();
    }
}
