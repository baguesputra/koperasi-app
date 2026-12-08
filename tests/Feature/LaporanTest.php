<?php

namespace Tests\Feature;

use App\Laporan\LaporanRegistry;
use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\AngsuranPercepatan;
use App\Models\JurnalKas;
use App\Models\PengajuanPercepatan;
use App\Models\Pinjaman;
use App\Models\ShuPeriode;
use App\Models\Simpanan;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LaporanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // ponytail: seed penuh rusak oleh CHECK constraint jurnal_kas lama (bug pre-existing),
        // cukup permission+role+user untuk halaman laporan
        $this->seed([
            PermissionSeeder::class,
            RoleSeeder::class,
            UserSeeder::class,
        ]);
    }

    private function loginSebagai(string $noKaryawan): User
    {
        $user = User::where('no_karyawan', $noKaryawan)->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    public function test_tanpa_permission_ditolak(): void
    {
        $tanpaRole = User::factory()->create();
        $this->actingAs($tanpaRole);

        $this->get(route('laporan.index'))->assertForbidden();
    }

    public function test_index_tampil_untuk_bendahara(): void
    {
        $this->loginSebagai('BEN-000001');

        $this->get(route('laporan.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Laporan/Index')
                ->has('kelompok.Keuangan', 4)
                ->has('kelompok.Operasional', 2));
    }

    /** Duplikat menu lain: angsuran sudah ada di Bendahara → Angsuran, audit di Pengaturan. */
    public function test_laporan_duplikat_tidak_ada_di_registry(): void
    {
        foreach (['pinjaman-jatuh-tempo', 'audit-log'] as $slug) {
            $this->assertFalse(LaporanRegistry::ada($slug));
        }

        $this->loginSebagai('BEN-000001');
        $this->get(route('laporan.show', 'audit-log'))->assertNotFound();
        $this->get(route('laporan.show', 'pinjaman-jatuh-tempo'))->assertNotFound();
    }

    public function test_arus_kas_basis_fisik_dengan_rekonsiliasi(): void
    {
        $user = $this->loginSebagai('BEN-000001');
        $bulanIni = now()->format('Y-m');
        $bulanLalu = now()->subMonth()->format('Y-m-d');

        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'topup_bulanan', 'kantong' => 'bank',
            'jumlah' => 5_000_000, 'saldo_setelah' => 5_000_000,
            'keterangan' => 'Topup bulan lalu', 'tanggal' => $bulanLalu, 'created_by' => $user->id,
        ]);
        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'pembayaran_angsuran', 'kantong' => 'pinjaman',
            'jumlah' => 1_000_000, 'saldo_setelah' => 6_000_000,
            'keterangan' => 'Angsuran tes', 'tanggal' => now(), 'created_by' => $user->id,
        ]);
        JurnalKas::create([
            'tipe' => 'keluar', 'kategori' => 'pencairan_pinjaman', 'kantong' => 'pinjaman',
            'jumlah' => 400_000, 'saldo_setelah' => 5_600_000,
            'keterangan' => 'Cair tes', 'tanggal' => now(), 'created_by' => $user->id,
        ]);
        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'pelunasan_resign_pinjaman', 'kantong' => 'pinjaman',
            'jumlah' => 2_000_000, 'saldo_setelah' => 7_600_000,
            'keterangan' => 'Pelunasan resign tes', 'tanggal' => now(), 'created_by' => $user->id,
        ]);

        $this->get(route('laporan.show', ['jenis' => 'arus-kas', 'dari' => $bulanIni, 'sampai' => $bulanIni]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Laporan/Show')
                ->where('hasil.kolom', ['Uraian', 'Nilai'])
                ->where('hasil.ringkasan.0.1', 'Rp 5.000.000')
                ->where('hasil.ringkasan.1.1', 'Rp 3.000.000')
                ->where('hasil.ringkasan.2.1', 'Rp 400.000')
                ->where('hasil.ringkasan.3.1', 'Rp 2.600.000')
                ->where('hasil.ringkasan.4.1', 'Rp 7.600.000')
                ->where('hasil.rows', fn ($rows) => collect($rows)->flatten()->contains('Saldo Akhir Aktual (Buku Kas)')));
    }

    public function test_arus_kas_filter_kantong_sebagai_label(): void
    {
        $user = $this->loginSebagai('BEN-000001');
        $bulanIni = now()->format('Y-m');

        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'topup_bulanan', 'kantong' => 'bank',
            'jumlah' => 1_000_000, 'saldo_setelah' => 1_000_000,
            'keterangan' => 'Topup tes', 'tanggal' => now(), 'created_by' => $user->id,
        ]);
        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'simpanan_wajib_masuk', 'kantong' => 'simpanan',
            'jumlah' => 200_000, 'saldo_setelah' => 1_200_000,
            'keterangan' => 'Wajib tes', 'tanggal' => now(), 'created_by' => $user->id,
        ]);

        $this->get(route('laporan.show', ['jenis' => 'arus-kas', 'dari' => $bulanIni, 'sampai' => $bulanIni, 'kantong' => 'bank']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('opsi.kantong.pinjaman', 'Dana Pinjaman')
                ->where('hasil.ringkasan.1.1', 'Rp 1.000.000')
                // Saldo akhir aktual = buku kas utuh (tanpa filter label).
                ->where('hasil.ringkasan.4.1', 'Rp 1.200.000'));

        $this->get(route('laporan.show', ['jenis' => 'arus-kas', 'dari' => $bulanIni, 'sampai' => $bulanIni]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hasil.ringkasan.1.1', 'Rp 1.200.000'));
    }

    public function test_neraca_seimbang_aktiva_sama_pasiva(): void
    {
        $user = $this->loginSebagai('BEN-000001');
        $hariIni = now()->format('Y-m-d');

        $anggota = Anggota::create([
            'user_id' => null, 'no_anggota' => 'ANG-NRC-001', 'nama' => 'Uji Neraca',
            'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops', 'jabatan' => 'staff',
            'tanggal_mulai_kerja' => now()->subYears(2), 'tanggal_jadi_anggota' => now()->subYears(2),
            'status' => 'aktif',
        ]);
        Simpanan::create([
            'anggota_id' => $anggota->id, 'jenis' => 'pokok', 'jumlah' => 100_000,
            'bulan_periode' => now()->format('Y-m'), 'tanggal_input' => now(), 'input_by' => $user->id,
        ]);
        Simpanan::create([
            'anggota_id' => $anggota->id, 'jenis' => 'wajib', 'jumlah' => 50_000,
            'bulan_periode' => now()->format('Y-m'), 'tanggal_input' => now(), 'input_by' => $user->id,
        ]);

        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'topup_bulanan', 'kantong' => 'bank',
            'jumlah' => 5_000_000, 'saldo_setelah' => 5_000_000,
            'keterangan' => 'Kas neraca', 'tanggal' => now(), 'created_by' => $user->id,
        ]);

        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id, 'nominal' => 1_200_000, 'tenor_bulan' => 3,
            'persentase_bunga' => 1, 'status' => 'aktif', 'tanggal_pengajuan' => $hariIni,
            'tanggal_pencairan' => $hariIni,
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjaman->id, 'cicilan_ke' => 1,
            'nominal_pokok' => 400_000, 'nominal_bunga' => 12_000, 'total_bayar' => 412_000,
            'tanggal_jatuh_tempo' => $hariIni, 'tanggal_konfirmasi_bayar' => $hariIni, 'status' => 'lunas',
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjaman->id, 'cicilan_ke' => 2,
            'nominal_pokok' => 400_000, 'nominal_bunga' => 8_000, 'total_bayar' => 408_000,
            'tanggal_jatuh_tempo' => $hariIni, 'status' => 'belum_bayar',
        ]);

        config([
            'koperasi.modal_tetap' => 3_000_000,
            'koperasi.laba_ditahan_historis' => 2_638_000,
        ]);

        $def = LaporanRegistry::ambil('neraca');
        $hasil = $def['data'](request()->merge(['tanggal' => $hariIni]));

        $nilai = fn (string $pos) => collect($hasil['rows'])->firstWhere(fn ($r) => $r[0] === $pos)[1];

        // Aktiva: kas 5jt + pinjaman beredar (1,2jt − 400rb) = 5,8jt.
        $this->assertEquals(800_000, $nilai('Pinjaman Beredar'));
        $this->assertEquals(5_800_000, $nilai('TOTAL AKTIVA'));
        // Pasiva — Kewajiban Lancar: tabungan 0 + dana sosial 0 + hutang 0 = 0.
        // Saldo Anggota Lama sudah dihapus dari Kewajiban Lancar.
        $this->assertNull(collect($hasil['rows'])->firstWhere(fn ($r) => $r[0] === 'Saldo Anggota Lama'));
        $this->assertEquals(0, $nilai('Total Kewajiban'));
        // Pasiva — Modal & Ekuitas: modal 3jt + pokok 100rb + wajib 50rb + cadangan ditahan 2,638jt + SHU 12rb = 5,8jt.
        $this->assertEquals(3_000_000, $nilai('Modal'));
        $this->assertEquals(100_000, $nilai('Simpanan Pokok'));
        $this->assertEquals(50_000, $nilai('Simpanan Wajib'));
        $this->assertEquals(2_638_000, $nilai('Dana Cadangan Ditahan'));
        $this->assertEquals(12_000, $nilai('Selisih Hasil Usaha'));
        $this->assertEquals(5_800_000, $nilai('Total Modal'));
        $this->assertEquals(5_800_000, $nilai('TOTAL KEWAJIBAN DAN MODAL'));

        $this->assertSame(
            ['Bank', 'Kas', 'Pinjaman Beredar'],
            array_column($hasil['skontro']['kiri']['kelompok'][0]['baris'], 'label')
        );
        $this->assertSame(
            ['Tabungan Anggota', 'Dana Sosial', 'Hutang'],
            array_column($hasil['skontro']['kanan']['kelompok'][0]['baris'], 'label')
        );
        $this->assertSame(
            ['Modal', 'Simpanan Pokok', 'Simpanan Wajib', 'Dana Cadangan Ditahan', 'Selisih Hasil Usaha'],
            array_column($hasil['skontro']['kanan']['kelompok'][1]['baris'], 'label')
        );

        $this->assertSame('Rp 0 — Seimbang', collect($hasil['ringkasan'])->firstWhere(fn ($r) => str_contains($r[0], 'Selisih'))[1]);

        $this->get(route('laporan.show', ['jenis' => 'neraca', 'tanggal' => $hariIni]))->assertOk();
    }

    public function test_laba_rugi_ditahan_mengakumulasi_sisa_shu_otomatis(): void
    {
        $this->loginSebagai('BEN-000001');

        config([
            'koperasi.modal_tetap' => 20_409_831,
            'koperasi.laba_ditahan_historis' => 17_663_447.20,
        ]);

        // Buat ShuPeriode final tahun lalu (2025)
        $periode2025 = ShuPeriode::create([
            'tahun_buku' => 2025,
            'total_shu' => 10_000_000,
            'pct_cadangan' => 0.10, // 1.000.000 (tidak dibagi)
            'pct_jasa_simpanan' => 0.20,
            'pct_jasa_transaksi' => 0.40,
            'pct_pengurus' => 0.10,
            'pct_pengawas' => 0.05,
            'pct_pendidikan' => 0.05, // 500.000 (tidak dibagi)
            'pct_sosial' => 0.05, // 500.000 (tidak dibagi)
            'pct_wilker' => 0.05, // 500.000 (tidak dibagi)
            'status' => 'final',
            'finalized_at' => now(),
        ]);

        $def = LaporanRegistry::ambil('neraca');
        $hasil = $def['data'](request()->merge(['tanggal' => '2026-07-31']));
        $nilai = fn (string $pos) => collect($hasil['rows'])->firstWhere(fn ($r) => $r[0] === $pos)[1];

        // Dana tak dibagi dari periode 2025 = 10jt - (20% + 40% + 10% + 5%) = 2,5jt.
        // Sisa SHU periode 2025 otomatis ditambahkan ke base 17.663.447,20!
        $this->assertEquals(20_409_831, $nilai('Modal'));
        $this->assertGreaterThan(17_663_447, $nilai('Dana Cadangan Ditahan'));
    }

    public function test_shu_menghitung_bunga_bank_bukan_modal(): void
    {
        $user = $this->loginSebagai('BEN-000001');
        $hariIni = now()->format('Y-m-d');

        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'topup_bulanan', 'sumber_topup' => 'bunga_bank', 'kantong' => 'bank',
            'jumlah' => 100_000, 'saldo_setelah' => 100_000,
            'keterangan' => 'Bunga bank SHU', 'tanggal' => now(), 'created_by' => $user->id,
        ]);
        JurnalKas::create([
            'tipe' => 'masuk', 'kategori' => 'topup_bulanan', 'sumber_topup' => 'modal', 'kantong' => 'bank',
            'jumlah' => 9_000_000, 'saldo_setelah' => 9_100_000,
            'keterangan' => 'Modal SHU', 'tanggal' => now(), 'created_by' => $user->id,
        ]);

        $def = LaporanRegistry::ambil('neraca');
        $hasil = $def['data'](request()->merge(['tanggal' => $hariIni]));

        $nilai = fn (string $pos) => collect($hasil['rows'])->firstWhere(fn ($r) => $r[0] === $pos)[1];

        // SHU = bunga angsuran 0 + bunga bank 100rb − beban 0. Modal tak masuk SHU.
        $this->assertEquals(100_000, $nilai('Selisih Hasil Usaha'));
    }

    public function test_neraca_piutang_mengikuti_cutoff(): void
    {
        $this->loginSebagai('BEN-000001');
        $hariIni = now()->format('Y-m-d');

        $anggota = Anggota::create([
            'user_id' => null, 'no_anggota' => 'ANG-NRC-002', 'nama' => 'Uji Cutoff',
            'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops', 'jabatan' => 'staff',
            'tanggal_mulai_kerja' => now()->subYears(2), 'tanggal_jadi_anggota' => now()->subYears(2),
            'status' => 'aktif',
        ]);
        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id, 'nominal' => 900_000, 'tenor_bulan' => 3,
            'persentase_bunga' => 1, 'status' => 'aktif', 'tanggal_pengajuan' => $hariIni,
            'tanggal_pencairan' => $hariIni,
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjaman->id, 'cicilan_ke' => 1,
            'nominal_pokok' => 300_000, 'nominal_bunga' => 9_000, 'total_bayar' => 309_000,
            'tanggal_jatuh_tempo' => $hariIni, 'tanggal_konfirmasi_bayar' => $hariIni, 'status' => 'lunas',
        ]);

        $def = LaporanRegistry::ambil('neraca');

        // Cut-off kemarin: pinjaman belum cair → pinjaman beredar 0.
        $kemarin = $def['data'](request()->merge(['tanggal' => now()->subDay()->format('Y-m-d')]));
        $nilaiKemarin = fn (string $pos) => collect($kemarin['rows'])->firstWhere(fn ($r) => $r[0] === $pos)[1];
        $this->assertEquals(0, $nilaiKemarin('Pinjaman Beredar'));

        // Cut-off hari ini: 900rb − 300rb = 600rb.
        $kini = $def['data'](request()->merge(['tanggal' => $hariIni]));
        $nilaiKini = fn (string $pos) => collect($kini['rows'])->firstWhere(fn ($r) => $r[0] === $pos)[1];
        $this->assertEquals(600_000, $nilaiKini('Pinjaman Beredar'));
    }

    public function test_export_excel_dan_pdf_berjalan(): void
    {
        $this->loginSebagai('BEN-000001');

        $this->get(route('laporan.export', ['jenis' => 'neraca', 'tanggal' => now()->format('Y-m-d')]))
            ->assertOk();

        $this->get(route('laporan.pdf', ['jenis' => 'neraca', 'tanggal' => now()->format('Y-m-d')]))
            ->assertOk();
    }

    public function test_rekap_iuran_pinjaman_satu_baris_per_anggota(): void
    {
        $this->loginSebagai('BEN-000001');
        $bulan = now()->format('Y-m');

        $anggota = Anggota::create([
            'user_id' => null, 'no_anggota' => 'ANG-LAP-001', 'nama' => 'Uji Rekap',
            'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops', 'jabatan' => 'staff',
            'tanggal_mulai_kerja' => now()->subYears(2), 'tanggal_jadi_anggota' => now()->subYears(2),
            'status' => 'aktif',
        ]);
        Simpanan::create([
            'anggota_id' => $anggota->id, 'jenis' => 'wajib', 'jumlah' => 45_000,
            'bulan_periode' => $bulan, 'tanggal_input' => now(), 'input_by' => 1,
        ]);
        Simpanan::create([
            'anggota_id' => $anggota->id, 'jenis' => 'dana_sosial', 'jumlah' => 5_000,
            'bulan_periode' => $bulan, 'tanggal_input' => now(), 'input_by' => 1,
        ]);
        $pinjaman = Pinjaman::create([
            'anggota_id' => $anggota->id, 'nominal' => 1_000_000, 'tenor_bulan' => 3,
            'persentase_bunga' => 1, 'status' => 'aktif', 'tanggal_pengajuan' => now()->format('Y-m-d'),
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjaman->id, 'cicilan_ke' => 1,
            'nominal_pokok' => 333_333, 'nominal_bunga' => 10_000, 'total_bayar' => 343_333,
            'tanggal_jatuh_tempo' => now()->format('Y-m-d'), 'status' => 'belum_bayar',
        ]);

        $def = LaporanRegistry::ambil('iuran-pinjaman-rekap');
        $hasil = $def['data'](request()->merge(['dari' => $bulan, 'sampai' => $bulan]));

        $baris = collect($hasil['rows'])->firstWhere(fn ($r) => $r[1] === 'Uji Rekap');
        $this->assertNotNull($baris);
        $this->assertEquals(0, $baris[2]); // iuran pokok
        $this->assertEquals(45_000, $baris[3]); // iuran wajib
        $this->assertEquals(5_000, $baris[4]); // asuransi sosial
        $this->assertEquals(333_333, $baris[5]); // pinjaman (pokok cicilan)
        $this->assertEquals(10_000, $baris[6]); // bunga
        $this->assertEquals(393_333, $baris[7]); // total
    }

    public function test_semua_laporan_dan_pdf_bisa_dirender(): void
    {
        $this->loginSebagai('ADM-000001');

        foreach (array_keys(LaporanRegistry::semua()) as $jenis) {
            $this->get(route('laporan.show', $jenis))->assertOk();
            $this->get(route('laporan.pdf', ['jenis' => $jenis, 'tanggal' => now()->format('Y-m-d')]))->assertOk();
            $this->get(route('laporan.export', ['jenis' => $jenis, 'dari' => now()->format('Y-m'), 'sampai' => now()->format('Y-m')]))->assertOk();
        }
    }

    /**
     * M-10: input filter tanggal/periode yang tidak valid tidak boleh menyebabkan 500.
     * Nilai aneh harus jatuh ke default dan tetap merender halaman (200).
     */
    public function test_filter_periode_invalid_tidak_menyebabkan_500(): void
    {
        $this->loginSebagai('ADM-000001');

        // tipe 'bulan' — ?bulan=abc sebelumnya Carbon::parse() meledak → 500.
        $this->get(route('laporan.show', ['jenis' => 'iuran-pinjaman-rekap', 'bulan' => 'abc']))
            ->assertOk();

        // tipe 'tanggal' — ?tanggal=bukan-tanggal.
        $this->get(route('laporan.show', ['jenis' => 'neraca', 'tanggal' => 'bukan-tanggal']))
            ->assertOk();

        // tipe 'rentang' — dari/sampai bukan format Y-m.
        $this->get(route('laporan.show', ['jenis' => 'arus-kas', 'dari' => 'xx', 'sampai' => 'yy']))
            ->assertOk();

        // tipe 'tahun' — non-numerik & di luar rentang wajar.
        $this->get(route('laporan.show', ['jenis' => 'pendapatan-bunga', 'tahun' => 'abc']))
            ->assertOk();
        $this->get(route('laporan.show', ['jenis' => 'pendapatan-bunga', 'tahun' => '99999']))
            ->assertOk();

        // PDF & export juga harus tahan input invalid.
        $this->get(route('laporan.pdf', ['jenis' => 'neraca', 'tanggal' => 'bukan-tanggal']))->assertOk();
        $this->get(route('laporan.export', ['jenis' => 'arus-kas', 'dari' => 'xx', 'sampai' => 'yy']))->assertOk();
    }

    public function test_pinjaman_per_status_filter_status_semua_periode_dan_cicilan_belum_bayar(): void
    {
        $this->loginSebagai('BEN-000001');
        $hariIni = now()->format('Y-m-d');
        $duaTahunLalu = now()->subYears(2)->format('Y-m-d');

        $buatAnggota = fn (string $no, string $nama) => Anggota::create([
            'user_id' => null, 'no_anggota' => $no, 'nama' => $nama,
            'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops', 'jabatan' => 'staff',
            'tanggal_mulai_kerja' => now()->subYears(3), 'tanggal_jadi_anggota' => now()->subYears(3),
            'status' => 'aktif',
        ]);

        // Pinjaman A: aktif lintas tahun (2 tahun lalu), cicilan 1 & 3 lunas, 2/4/5 belum bayar.
        $anggotaA = $buatAnggota('ANG-PJM-A', 'Anggota Lintas Tahun');
        $pinjamanA = Pinjaman::create([
            'anggota_id' => $anggotaA->id, 'nominal' => 1_000_000, 'tenor_bulan' => 5,
            'persentase_bunga' => 1, 'status' => 'aktif', 'tanggal_pengajuan' => $duaTahunLalu,
            'tanggal_pencairan' => $duaTahunLalu,
        ]);
        foreach (range(1, 5) as $ke) {
            $lunas = in_array($ke, [1, 3], true);
            Angsuran::create([
                'pinjaman_id' => $pinjamanA->id, 'cicilan_ke' => $ke,
                'nominal_pokok' => 200_000, 'nominal_bunga' => 10_000, 'total_bayar' => 210_000,
                'tanggal_jatuh_tempo' => now()->subMonths(5 - $ke)->format('Y-m-d'),
                'tanggal_konfirmasi_bayar' => $lunas ? $hariIni : null,
                'status' => $lunas ? 'lunas' : 'belum_bayar',
            ]);
        }

        // Pinjaman B: aktif bulan ini dengan pengajuan pelunasan total aktif.
        $anggotaB = $buatAnggota('ANG-PJM-B', 'Anggota Percepatan Aktif');
        $pinjamanB = Pinjaman::create([
            'anggota_id' => $anggotaB->id, 'nominal' => 1_000_000, 'tenor_bulan' => 2,
            'persentase_bunga' => 1, 'status' => 'aktif', 'tanggal_pengajuan' => $hariIni,
            'tanggal_pencairan' => $hariIni,
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjamanB->id, 'cicilan_ke' => 1,
            'nominal_pokok' => 500_000, 'nominal_bunga' => 10_000, 'total_bayar' => 510_000,
            'tanggal_jatuh_tempo' => $hariIni, 'tanggal_konfirmasi_bayar' => $hariIni, 'status' => 'lunas',
        ]);
        Angsuran::create([
            'pinjaman_id' => $pinjamanB->id, 'cicilan_ke' => 2,
            'nominal_pokok' => 500_000, 'nominal_bunga' => 10_000, 'total_bayar' => 510_000,
            'tanggal_jatuh_tempo' => now()->addMonth()->format('Y-m-d'), 'status' => 'digantikan',
        ]);
        $percepatan = PengajuanPercepatan::create([
            'pinjaman_id' => $pinjamanB->id, 'tipe' => 'lunas_total',
            'tenor_lama' => 2, 'tenor_baru' => null,
            'sisa_pokok_saat_approval' => 500_000, 'nominal_final' => 505_000,
            'bulan_berlaku' => 'bulan_ini', 'keterangan' => 'Pelunasan cepat',
            'status' => 'aktif', 'tanggal_pengajuan' => $hariIni,
        ]);
        AngsuranPercepatan::create([
            'pengajuan_percepatan_id' => $percepatan->id, 'cicilan_ke' => 1,
            'nominal_pokok' => 500_000, 'nominal_bunga' => 5_000, 'total_bayar' => 505_000,
            'tanggal_jatuh_tempo' => $hariIni, 'status' => 'belum_bayar',
        ]);

        // Pinjaman C: lunas bulan ini.
        $anggotaC = $buatAnggota('ANG-PJM-C', 'Anggota Sudah Lunas');
        Pinjaman::create([
            'anggota_id' => $anggotaC->id, 'nominal' => 500_000, 'tenor_bulan' => 2,
            'persentase_bunga' => 1, 'status' => 'lunas', 'tanggal_pengajuan' => $hariIni,
        ]);

        // Pinjaman D: disetujui sekretaris bulan ini.
        $anggotaD = $buatAnggota('ANG-PJM-D', 'Anggota Disetujui Sekretaris');
        Pinjaman::create([
            'anggota_id' => $anggotaD->id, 'nominal' => 750_000, 'tenor_bulan' => 3,
            'persentase_bunga' => 1, 'status' => 'approved_admin', 'tanggal_pengajuan' => $hariIni,
        ]);

        // Pinjaman E: ditolak bulan ini (tidak masuk nominal terealisasi).
        $anggotaE = $buatAnggota('ANG-PJM-E', 'Anggota Ditolak');
        Pinjaman::create([
            'anggota_id' => $anggotaE->id, 'nominal' => 2_000_000, 'tenor_bulan' => 4,
            'persentase_bunga' => 1, 'status' => 'ditolak', 'tanggal_pengajuan' => $hariIni,
        ]);

        // 1. Default (rentang tahun berjalan, semua status): A tidak masuk; B, D, C, E masuk & terkelompok per status.
        $this->get(route('laporan.show', 'pinjaman-per-status'))
            ->assertOk()
            ->assertInertia(function ($page) {
                $page->where('opsi.status_pinjaman.approved_admin', 'Disetujui Sekretaris')
                    ->where('opsi.status_pinjaman.aktif', 'Aktif')
                    ->where('hasil.kolom', ['No', 'Nama', 'Cabang', 'Tgl Pengajuan', 'Status', 'Nominal', 'Tenor', 'Sisa Cicilan', 'Cicilan Belum Bayar', 'Sisa Tagihan'])
                    ->where('hasil.rataKanan', [5, 9])
                    ->has('hasil.rows', 12)
                    ->has('hasil.gayaBaris', 12)
                    ->where('hasil.rows.0.0', 'Pinjaman Aktif (Berjalan)')
                    ->where('hasil.gayaBaris.0', 'section')
                    ->where('hasil.totals.1', 'Total Keseluruhan')
                    ->where('hasil.totals.5', 4_250_000)
                    ->where('hasil.totals.6', '4 pinjaman')
                    ->where('hasil.totals.7', '1x')
                    ->where('hasil.totals.9', 505_000);

                $rows = collect($page->toArray()['props']['hasil']['rows']);
                $this->assertNull($rows->firstWhere(fn ($r) => ($r[1] ?? null) === 'Anggota Lintas Tahun'));

                $rowC = $rows->firstWhere(fn ($r) => ($r[1] ?? null) === 'Anggota Sudah Lunas');
                $this->assertSame('Lunas', $rowC[4]);
                $this->assertSame(500_000, $rowC[5]);
                $this->assertSame('2 bln', $rowC[6]);
                $this->assertSame('-', $rowC[7]);
                $this->assertSame('-', $rowC[8]);
                $this->assertSame('-', $rowC[9]);

                $rowD = $rows->firstWhere(fn ($r) => ($r[1] ?? null) === 'Anggota Disetujui Sekretaris');
                $this->assertSame('Disetujui Sekretaris', $rowD[4]);
                $this->assertSame('-', $rowD[7]);

                $rowSubTolak = $rows->firstWhere(fn ($r) => ($r[1] ?? null) === 'Subtotal Ditolak / Dibatalkan');
                $this->assertSame(2_000_000, $rowSubTolak[5]);

                $ringkasan = collect($page->toArray()['props']['hasil']['ringkasan'])->pluck(1, 0);
                $this->assertSame('4 pinjaman (1 aktif)', $ringkasan['Total Pinjaman']);
                $this->assertSame('Rp 1.500.000', $ringkasan['Nominal Terealisasi (Cair)']);
                $this->assertSame('Rp 500.000', $ringkasan['Sisa Pokok Aktif (Neraca)']);
                $this->assertSame('Rp 505.000', $ringkasan['Sisa Tagihan (Pokok + Bunga)']);
            });

        // 2. Filter status aktif pada rentang default: tampil flat (tanpa grouping) & hanya B tampil.
        $this->get(route('laporan.show', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'aktif']))
            ->assertOk()
            ->assertInertia(function ($page) {
                $page->where('hasil.gayaBaris', null)
                    ->has('hasil.rows', 1)
                    ->where('hasil.rows.0.1', 'Anggota Percepatan Aktif')
                    ->where('hasil.rows.0.4', 'Aktif')
                    ->where('hasil.rows.0.5', 1_000_000)
                    ->where('hasil.rows.0.6', '2 bln')
                    ->where('hasil.rows.0.7', '1x')
                    ->where('hasil.rows.0.8', 'Pelunasan Total')
                    ->where('hasil.rows.0.9', 505_000);
            });

        // 3. Filter status aktif + semua_periode=1: A dan B tampil dengan indikator terlambat pada A & Sisa Pokok Rp 1.100.000.
        $this->get(route('laporan.show', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'aktif', 'semua_periode' => 1]))
            ->assertOk()
            ->assertInertia(function ($page) {
                $page->where('periodeLabel', 'Semua Periode')
                    ->where('filter.semua_periode', '1')
                    ->where('hasil.gayaBaris', null)
                    ->has('hasil.rows', 2)
                    ->where('hasil.rows.0.1', 'Anggota Lintas Tahun')
                    ->where('hasil.rows.0.5', 1_000_000)
                    ->where('hasil.rows.0.6', '5 bln')
                    ->where('hasil.rows.0.7', '3x')
                    ->where('hasil.rows.0.8', 'Cicilan ke-2 (Terlambat)')
                    ->where('hasil.rows.0.9', 630_000)
                    ->where('hasil.totals.5', 2_000_000)
                    ->where('hasil.totals.7', '4x')
                    ->where('hasil.totals.9', 1_135_000);

                $ringkasan = collect($page->toArray()['props']['hasil']['ringkasan'])->pluck(1, 0);
                $this->assertSame('2 pinjaman (1 menunggak)', $ringkasan['Total Pinjaman']);
                $this->assertSame('Rp 1.100.000', $ringkasan['Sisa Pokok Aktif (Neraca)']);
            });

        // 4. Filter status approved_admin tampil flat.
        $this->get(route('laporan.show', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'approved_admin']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('hasil.gayaBaris', null)
                ->has('hasil.rows', 1)
                ->where('hasil.rows.0.1', 'Anggota Disetujui Sekretaris'));

        // 5. Status tidak valid fallback bersih ke semua status.
        $this->get(route('laporan.show', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'tidak_valid']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filter.status_pinjaman', '')
                ->has('hasil.rows', 12));

        // 6. Export Excel & PDF dengan mode grouping dan filter aktif berjalan mulus.
        $this->get(route('laporan.pdf', ['jenis' => 'pinjaman-per-status', 'semua_periode' => 1]))
            ->assertOk();
        $this->get(route('laporan.export', ['jenis' => 'pinjaman-per-status', 'semua_periode' => 1]))
            ->assertOk();
        $this->get(route('laporan.pdf', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'aktif', 'semua_periode' => 1]))
            ->assertOk();
        $this->get(route('laporan.export', ['jenis' => 'pinjaman-per-status', 'status_pinjaman' => 'aktif', 'semua_periode' => 1]))
            ->assertOk();
    }

    public function test_redaksi_dan_keterbacaan_data_laporan_akunting(): void
    {
        $this->loginSebagai('BEN-000001');

        Anggota::create([
            'user_id' => null, 'no_anggota' => 'ANG-RDK-001', 'no_karyawan' => 'KRY-RDK-001',
            'nama' => 'Anggota Masa Kerja', 'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops',
            'jabatan' => 'Staff', 'tanggal_mulai_kerja' => now()->subMonths(2),
            'tanggal_jadi_anggota' => now()->subMonths(2), 'status' => 'aktif',
        ]);
        Anggota::create([
            'user_id' => null, 'no_anggota' => 'ANG-RDK-002', 'no_karyawan' => 'KRY-RDK-002',
            'nama' => 'Anggota Oktober', 'cabang' => 'Banjarmasin', 'unit_bisnis' => 'Ops',
            'jabatan' => 'Staff', 'tanggal_mulai_kerja' => '2025-10-15',
            'tanggal_jadi_anggota' => '2025-10-15', 'status' => 'aktif',
        ]);

        // 1. Daftar Anggota: Lama Keanggotaan rapi & tanggal berbahasa Indonesia.
        $daftar = LaporanRegistry::ambil('anggota-daftar')['data'](request());
        $baris = collect($daftar['rows'])->firstWhere(fn ($r) => $r[1] === 'Anggota Masa Kerja');
        $this->assertNotNull($baris);
        $this->assertMatchesRegularExpression('/^(\d+ thn( \d+ bln)?|\d+ bln|< 1 bln)$/', $baris[6]);

        $barisOktober = collect($daftar['rows'])->firstWhere(fn ($r) => $r[1] === 'Anggota Oktober');
        $this->assertNotNull($barisOktober);
        $this->assertSame('15 Okt 2025', $barisOktober[5]);

        // 2. Neraca & Laba Rugi: catatan bebas istilah teknis sistem.
        $neraca = LaporanRegistry::ambil('neraca')['data'](request());
        $this->assertStringNotContainsString('neraca.xls', (string) $neraca['catatan']);
        $this->assertStringNotContainsString('20.409.831', (string) $neraca['catatan']);

        $labaRugiDef = LaporanRegistry::ambil('laba-rugi');
        $this->assertSame('Laporan Laba Rugi', $labaRugiDef['judul']);
        $labaRugi = $labaRugiDef['data'](request());
        $this->assertStringNotContainsString('bunga_bank', (string) $labaRugi['catatan']);
        $this->assertStringNotContainsString('tipe tak dikenal', (string) $labaRugi['catatan']);

        // 3. Setoran Bulanan: header kolom jumlah anggota.
        $setoran = LaporanRegistry::ambil('setoran-bulanan')['data'](request());
        $this->assertSame('Jumlah Anggota', $setoran['kolom'][1]);

        // 4. Arus Kas: catatan bebas kata "Kantong".
        $arusKas = LaporanRegistry::ambil('arus-kas')['data'](request());
        $this->assertStringNotContainsString('Kantong', (string) $arusKas['catatan']);
    }
}
