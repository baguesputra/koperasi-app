<?php

namespace App\Services\Keuangan;

use App\Laporan\LaporanRegistry;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Pinjaman;
use App\Models\RekeningAnggota;
use App\Models\RekeningTabungan;
use App\Models\ShuDetail;
use App\Models\ShuKomponenPembayaran;
use App\Models\ShuPencairanBatch;
use App\Models\ShuPeriode;
use App\Models\Simpanan;
use App\Models\TabunganTransaksi;
use App\Services\Dokumen\PenomoranDokumenService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Modul Pembagian SHU tahunan (mirror Excel "Komponen Pembagian SHU 2024").
 *
 * Rumus per anggota (sheet Distribusi SHU):
 *   modal     = simp_pokok + simp_wajib (akumulasi, bukan setahun)
 *   transaksi = total nominal pinjaman CAIR dalam tahun buku
 *   shu_modal     = modal / total_modal × pool_jasa_simpanan
 *   shu_transaksi = transaksi / total_transaksi × pool_jasa_transaksi
 *   shu_bruto = shu_modal + shu_transaksi
 *   shu_bersih = FLOOR(shu_bruto, 1000) (pembulatan ke bawah ribuan)
 *
 * Hanya anggota aktif yang dihitung; resign/nonaktif diexclude
 * (Excel 2024: 6 nama di Iuran Wajib tidak masuk Distribusi).
 */
class ShuService
{
    public const STATUS_CAIIR = ['aktif', 'lunas'];

    public const PERSEN_DEFAULT = [
        'pct_cadangan' => 0.10,
        'pct_jasa_simpanan' => 0.20,
        'pct_jasa_transaksi' => 0.40,
        'pct_pengurus' => 0.15,
        'pct_pengawas' => 0.05,
        'pct_pendidikan' => 0.05,
        'pct_sosial' => 0.0,
        'pct_wilker' => 0.05,
    ];

    public function __construct(
        private JurnalKasService $jurnalKas,
        private ?PenomoranDokumenService $penomoran = null,
    ) {
        $this->penomoran ??= app(PenomoranDokumenService::class);
    }

    /** Total SHU dari Laba Rugi YTD (pengganti link eksternal [2]YTD Excel). */
    public function totalShuDariLaba(int $tahun): float
    {
        return LaporanRegistry::totalShu($tahun);
    }

    public function buatPeriode(int $tahun, ?array $persen, ?float $totalShu, int $userId, ?array $custom = null): ShuPeriode
    {
        if (ShuPeriode::where('tahun_buku', $tahun)->exists()) {
            throw new RuntimeException("Periode SHU tahun {$tahun} sudah ada.");
        }

        [$persen, $custom] = $this->normalkanPersenDanCustom($persen ?? self::PERSEN_DEFAULT, $custom ?? []);

        $periode = DB::transaction(function () use ($tahun, $persen, $custom, $totalShu) {
            $periode = ShuPeriode::create([
                'tahun_buku' => $tahun,
                'total_shu' => $totalShu ?? $this->totalShuDariLaba($tahun),
                ...$persen,
                'status' => 'draft',
            ]);
            $this->sinkronCustom($periode, $custom);

            return $periode;
        });

        AuditLog::catat(
            aksi: 'shu_periode_dibuat',
            keterangan: "Periode SHU {$tahun} dibuat, total: ".number_format((float) $periode->total_shu, 0, ',', '.'),
            dataBaru: ['shu_periode_id' => $periode->id, 'tahun_buku' => $tahun],
            userId: $userId,
        );

        return $periode;
    }

    public function ubahPersen(ShuPeriode $periode, array $persen, int $userId, ?array $custom = null): ShuPeriode
    {
        $this->wajibDraft($periode);
        // $custom null = custom lama dipertahankan (ikut validasi total);
        // array (boleh kosong) = sync ke daftar itu (tambah/hapus custom).
        $custom ??= $periode->customKomponen()->get(['slug', 'label', 'persen'])
            ->map(fn ($r) => ['label' => $r->label, 'persen' => (float) $r->persen])->all();
        [$persen, $custom] = $this->normalkanPersenDanCustom($persen, $custom);

        DB::transaction(function () use ($periode, $persen, $custom) {
            $periode->update($persen);
            $this->sinkronCustom($periode, $custom);
        });

        AuditLog::catat(
            aksi: 'shu_persen_diubah',
            keterangan: "Persentase SHU {$periode->tahun_buku} diubah.",
            dataBaru: ['shu_periode_id' => $periode->id, 'persen' => $persen],
            userId: $userId,
        );

        return $periode->refresh();
    }

    /**
     * Hitung ulang seluruh rincian anggota (draft saja).
     * Return ringkasan angka untuk preview.
     */
    public function hitung(ShuPeriode $periode, int $userId): array
    {
        $this->wajibDraft($periode);
        $tahun = $periode->tahun_buku;

        $simpanan = Simpanan::query()
            ->join('anggota', 'anggota.id', '=', 'simpanan.anggota_id')
            ->where('anggota.status', 'aktif')
            ->whereIn('simpanan.jenis', ['pokok', 'wajib'])
            // Cutoff: hanya simpanan s/d akhir tahun buku. Setoran tahun berikutnya
            // (mis. Jan–Apr 2027 saat SHU 2026 dibagi) tidak ikut ke komponen modal.
            ->where('simpanan.tanggal_input', '<=', sprintf('%04d-12-31 23:59:59', $tahun))
            ->groupBy('simpanan.anggota_id')
            ->selectRaw("simpanan.anggota_id as anggota_id,
                SUM(CASE WHEN simpanan.jenis = 'pokok' THEN simpanan.jumlah ELSE 0 END) as pokok,
                SUM(CASE WHEN simpanan.jenis = 'wajib' THEN simpanan.jumlah ELSE 0 END) as wajib")
            ->get()
            ->keyBy('anggota_id');

        $transaksi = Pinjaman::query()
            ->join('anggota', 'anggota.id', '=', 'pinjaman.anggota_id')
            ->where('anggota.status', 'aktif')
            ->whereIn('pinjaman.status', self::STATUS_CAIIR)
            ->whereNotNull('pinjaman.tanggal_pencairan')
            ->whereBetween('pinjaman.tanggal_pencairan', [
                Carbon::create($tahun, 1, 1)->startOfDay(),
                Carbon::create($tahun, 12, 31)->endOfDay(),
            ])
            ->groupBy('pinjaman.anggota_id')
            ->selectRaw('pinjaman.anggota_id as anggota_id, SUM(pinjaman.nominal) as total')
            ->get()
            ->keyBy('anggota_id');

        $anggotaIds = $simpanan->keys()->merge($transaksi->keys())->unique();

        $baris = [];
        $totalModal = 0.0;
        $totalTransaksi = 0.0;
        foreach ($anggotaIds as $anggotaId) {
            $pokok = (float) ($simpanan[$anggotaId]->pokok ?? 0);
            $wajib = (float) ($simpanan[$anggotaId]->wajib ?? 0);
            $modal = $pokok + $wajib;
            $cair = (float) ($transaksi[$anggotaId]->total ?? 0);
            if ($modal <= 0 && $cair <= 0) {
                continue;
            }
            $baris[$anggotaId] = ['pokok' => $pokok, 'wajib' => $wajib, 'modal' => $modal, 'transaksi' => $cair];
            $totalModal += $modal;
            $totalTransaksi += $cair;
        }

        $komponen = $periode->nominalKomponen();
        $poolSimpanan = $komponen['jasa_simpanan'];
        $poolTransaksi = $komponen['jasa_transaksi'];

        DB::transaction(function () use ($periode, $baris, $totalModal, $totalTransaksi, $poolSimpanan, $poolTransaksi) {
            $terlihat = [];
            $rowsUpsert = [];
            $waktu = now();

            foreach ($baris as $anggotaId => $b) {
                $shuModal = $totalModal > 0 ? $b['modal'] / $totalModal * $poolSimpanan : 0;
                $shuTrx = $totalTransaksi > 0 ? $b['transaksi'] / $totalTransaksi * $poolTransaksi : 0;
                $bruto = $shuModal + $shuTrx;
                $bersih = floor($bruto / 1000) * 1000;

                $rowsUpsert[] = [
                    'shu_periode_id' => $periode->id,
                    'anggota_id' => $anggotaId,
                    'simp_pokok' => round($b['pokok'], 2),
                    'simp_wajib' => round($b['wajib'], 2),
                    'modal' => round($b['modal'], 2),
                    'transaksi' => round($b['transaksi'], 2),
                    'shu_modal' => round($shuModal, 2),
                    'shu_transaksi' => round($shuTrx, 2),
                    'shu_bruto' => round($bruto, 2),
                    'shu_bersih' => $bersih,
                    'created_at' => $waktu,
                    'updated_at' => $waktu,
                ];
                $terlihat[] = $anggotaId;
            }

            if ($rowsUpsert !== []) {
                foreach (array_chunk($rowsUpsert, 500) as $chunk) {
                    ShuDetail::upsert(
                        $chunk,
                        ['shu_periode_id', 'anggota_id'],
                        ['simp_pokok', 'simp_wajib', 'modal', 'transaksi', 'shu_modal', 'shu_transaksi', 'shu_bruto', 'shu_bersih', 'updated_at']
                    );
                }
            }

            ShuDetail::where('shu_periode_id', $periode->id)
                ->when($terlihat !== [], fn ($q) => $q->whereNotIn('anggota_id', $terlihat))
                ->delete();
        });

        AuditLog::catat(
            aksi: 'shu_dihitung',
            keterangan: "SHU {$tahun} dihitung: ".count($baris).' anggota.',
            dataBaru: ['shu_periode_id' => $periode->id, 'anggota' => count($baris)],
            userId: $userId,
        );

        return $this->ringkasan($periode);
    }

    /** Ringkasan angka periode: komponen + total distribusi + sisa (mirror F20/F24/O15/J247 Excel). */
    public function ringkasan(ShuPeriode $periode): array
    {
        $periode->loadMissing('customKomponen');
        $komponen = $periode->nominalKomponen();
        $agregat = ShuDetail::where('shu_periode_id', $periode->id)
            ->selectRaw("COUNT(*) as anggota, COALESCE(SUM(modal),0) as modal,
                COALESCE(SUM(transaksi),0) as transaksi, COALESCE(SUM(shu_bruto),0) as bruto,
                COALESCE(SUM(shu_bersih),0) as bersih,
                SUM(CASE WHEN status_bayar = 'sudah' THEN 1 ELSE 0 END) as sudah_bayar,
                COALESCE(SUM(CASE WHEN status_bayar = 'sudah' THEN shu_bersih ELSE 0 END),0) as terbayar,
                SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'belum' AND pilihan_anggota = 'belum' THEN 1 ELSE 0 END) as belum_memilih,
                COALESCE(SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'belum' AND pilihan_anggota = 'belum' THEN shu_bersih ELSE 0 END), 0) as belum_memilih_nominal,
                SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'belum' AND pilihan_anggota = 'cairkan' THEN 1 ELSE 0 END) as siap_dicairkan,
                COALESCE(SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'belum' AND pilihan_anggota = 'cairkan' THEN shu_bersih ELSE 0 END), 0) as siap_dicairkan_nominal,
                SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'belum' AND pilihan_anggota = 'cairkan' AND (rekening_nomor IS NULL OR rekening_nomor = '') THEN 1 ELSE 0 END) as siap_tanpa_rekening,
                SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'sudah' AND (metode_penyaluran IS NULL OR metode_penyaluran != 'tabungan') THEN 1 ELSE 0 END) as sudah_dicairkan,
                COALESCE(SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'sudah' AND (metode_penyaluran IS NULL OR metode_penyaluran != 'tabungan') THEN shu_bersih ELSE 0 END), 0) as sudah_dicairkan_nominal,
                SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'sudah' AND metode_penyaluran = 'tabungan' THEN 1 ELSE 0 END) as sudah_ditabungkan,
                COALESCE(SUM(CASE WHEN shu_bersih > 0 AND status_bayar = 'sudah' AND metode_penyaluran = 'tabungan' THEN shu_bersih ELSE 0 END), 0) as sudah_ditabungkan_nominal")
            ->first();

        $poolAnggota = $komponen['jasa_simpanan'] + $komponen['jasa_transaksi'];
        $sisaPembulatan = round($poolAnggota - (float) ($agregat->bruto ?? 0), 2);
        $belumDiserahkan = round((float) ($agregat->bruto ?? 0) - (float) ($agregat->bersih ?? 0), 2);
        $danaDibagi = $poolAnggota + $komponen['pengurus'] + $komponen['pengawas'];
        // Tak dibagi = sisa total (cadangan + pendidikan + sosial + wilker + semua custom).
        $danaTakDibagi = round((float) $periode->total_shu - $danaDibagi, 2);

        $rincianPengurus = $periode->pengurus_rincian ?? [];
        $totalPengurusRiil = ! empty($rincianPengurus) ? (float) collect($rincianPengurus)->sum('nominal') : 0.0;
        $sisaPengurus = $totalPengurusRiil > 0 ? max(0.0, round((float) ($komponen['pengurus'] ?? 0) - $totalPengurusRiil, 2)) : 0.0;

        $rincianPengawas = $periode->pengawas_rincian ?? [];
        $totalPengawasRiil = ! empty($rincianPengawas) ? (float) collect($rincianPengawas)->sum('nominal') : 0.0;
        $sisaPengawas = $totalPengawasRiil > 0 ? max(0.0, round((float) ($komponen['pengawas'] ?? 0) - $totalPengawasRiil, 2)) : 0.0;

        $totalSisaDana = round($belumDiserahkan + $sisaPengurus + $sisaPengawas, 2);

        $komponenBayar = $periode->relationLoaded('pembayaranKomponen')
            ? $periode->pembayaranKomponen
            : $periode->pembayaranKomponen()->get();
        $totalNominalKomponen = (float) $komponenBayar->sum('nominal');
        $terbayarKomponen = (float) $komponenBayar->where('status_bayar', 'sudah')->sum('nominal');
        $sudahBayarKomponen = (int) $komponenBayar->where('status_bayar', 'sudah')->count();
        $jumlahKomponenBayar = (int) $komponenBayar->count();

        $penyaluranAgg = $agregat;

        return [
            'komponen' => $komponen,
            'custom' => $periode->daftarCustom(),
            'pool_anggota' => round($poolAnggota, 2),
            'dana_dibagi' => round($danaDibagi, 2),
            'dana_tak_dibagi' => $danaTakDibagi,
            'anggota' => (int) ($agregat->anggota ?? 0),
            'total_modal' => (float) ($agregat->modal ?? 0),
            'total_transaksi' => (float) ($agregat->transaksi ?? 0),
            'total_bruto' => (float) ($agregat->bruto ?? 0),
            'total_bersih' => (float) ($agregat->bersih ?? 0),
            'sisa_pembulatan' => $sisaPembulatan,
            'belum_diserahkan' => $belumDiserahkan,
            'sisa_dana' => [
                'anggota' => $belumDiserahkan,
                'pengurus' => $sisaPengurus,
                'pengawas' => $sisaPengawas,
                'total' => $totalSisaDana,
                'alokasi_pengurus' => (float) ($komponen['pengurus'] ?? 0),
                'dibagikan_pengurus' => $totalPengurusRiil,
                'alokasi_pengawas' => (float) ($komponen['pengawas'] ?? 0),
                'dibagikan_pengawas' => $totalPengawasRiil,
            ],
            'sudah_bayar' => (int) ($agregat->sudah_bayar ?? 0),
            'terbayar' => (float) ($agregat->terbayar ?? 0),
            'total_komponen_bayar' => $totalNominalKomponen,
            'terbayar_komponen' => $terbayarKomponen,
            'sudah_bayar_komponen' => $sudahBayarKomponen,
            'jumlah_komponen_bayar' => $jumlahKomponenBayar,
            'penyaluran' => [
                'belum_memilih' => (int) ($penyaluranAgg->belum_memilih ?? 0),
                'belum_memilih_nominal' => (float) ($penyaluranAgg->belum_memilih_nominal ?? 0),
                'siap_dicairkan' => (int) ($penyaluranAgg->siap_dicairkan ?? 0),
                'siap_dicairkan_nominal' => (float) ($penyaluranAgg->siap_dicairkan_nominal ?? 0),
                'siap_tanpa_rekening' => (int) ($penyaluranAgg->siap_tanpa_rekening ?? 0),
                'sudah_dicairkan' => (int) ($penyaluranAgg->sudah_dicairkan ?? 0),
                'sudah_dicairkan_nominal' => (float) ($penyaluranAgg->sudah_dicairkan_nominal ?? 0),
                'sudah_ditabungkan' => (int) ($penyaluranAgg->sudah_ditabungkan ?? 0),
                'sudah_ditabungkan_nominal' => (float) ($penyaluranAgg->sudah_ditabungkan_nominal ?? 0),
            ],
        ];
    }

    public function simpanRincianPengelola(ShuPeriode $periode, ?array $pengurus, ?array $pengawas, int $userId): ShuPeriode
    {
        $this->wajibDraft($periode);

        $komponen = $periode->nominalKomponen();
        $rincianPengurus = $this->normalkanRincianPengurus($pengurus);
        $rincianPengawas = $this->normalkanRincian($pengawas);

        $totalPengurus = round((float) collect($rincianPengurus)->sum('nominal'), 2);
        $paguPengurus = round((float) ($komponen['pengurus'] ?? 0), 2);
        if ($totalPengurus > $paguPengurus + 0.01) {
            throw new RuntimeException('Total rincian SHU pengurus (Rp '.number_format($totalPengurus, 0, ',', '.').') melebihi alokasi komponen pengurus (Rp '.number_format($paguPengurus, 0, ',', '.').').');
        }

        $totalPengawas = round((float) collect($rincianPengawas)->sum('nominal'), 2);
        $paguPengawas = round((float) ($komponen['pengawas'] ?? 0), 2);
        if ($totalPengawas > $paguPengawas + 0.01) {
            throw new RuntimeException('Total rincian SHU pengawas (Rp '.number_format($totalPengawas, 0, ',', '.').') melebihi alokasi komponen pengawas (Rp '.number_format($paguPengawas, 0, ',', '.').').');
        }

        $periode->update([
            'pengurus_rincian' => $rincianPengurus,
            'pengawas_rincian' => $rincianPengawas,
        ]);

        AuditLog::catat(
            aksi: 'shu_rincian_pengelola_disimpan',
            keterangan: "Rincian pengurus/pengawas SHU {$periode->tahun_buku} disimpan.",
            dataBaru: ['shu_periode_id' => $periode->id],
            userId: $userId,
        );

        return $periode->refresh();
    }

    public function finalisasi(ShuPeriode $periode, int $userId, ?string $batasPilihan = null): ShuPeriode
    {
        if ($periode->status !== 'diajukan') {
            throw new RuntimeException('Hanya periode yang Diajukan (selesai dibahas) bisa difinalisasi.');
        }

        // Snapshot total SHU terbaru dari Laba Rugi bila masih nol.
        if ((float) $periode->total_shu <= 0) {
            $periode->total_shu = $this->totalShuDariLaba($periode->tahun_buku);
        }

        $periode->update([
            'status' => 'final',
            'finalized_by' => $userId,
            'finalized_at' => now(),
            'batas_pilihan_at' => $batasPilihan ? Carbon::parse($batasPilihan)->toDateString() : $periode->batas_pilihan_at,
        ]);

        $this->syncPembayaranKomponen($periode);

        AuditLog::catat(
            aksi: 'shu_difinalisasi',
            keterangan: "SHU {$periode->tahun_buku} difinalisasi, total: ".number_format((float) $periode->total_shu, 0, ',', '.'),
            dataBaru: [
                'shu_periode_id' => $periode->id,
                'batas_pilihan_at' => $periode->batas_pilihan_at?->toDateString(),
            ],
            userId: $userId,
        );

        return $periode->refresh();
    }

    public function ubahBatasPilihan(ShuPeriode $periode, ?string $batasPilihan, int $userId): ShuPeriode
    {
        if (! $periode->isFinal()) {
            throw new RuntimeException('Batas waktu pilihan hanya dapat diatur setelah periode difinalisasi.');
        }

        $tanggalBaru = $batasPilihan ? Carbon::parse($batasPilihan)->toDateString() : null;
        $tanggalLama = $periode->batas_pilihan_at?->toDateString();

        $periode->update(['batas_pilihan_at' => $tanggalBaru]);

        AuditLog::catat(
            aksi: 'shu_batas_pilihan_diubah',
            keterangan: "Batas pilihan penyaluran SHU {$periode->tahun_buku} diubah menjadi ".($tanggalBaru ?? 'tanpa batas').'.',
            dataLama: ['batas_pilihan_at' => $tanggalLama],
            dataBaru: ['batas_pilihan_at' => $tanggalBaru],
            userId: $userId,
        );

        return $periode->refresh();
    }

    /**
     * Tetapkan pilihan default = 'cairkan' bagi anggota yang belum memilih
     * (dipanggil otomatis saat lewat batas_pilihan_at atau manual oleh pengurus).
     */
    public function terapkanDefaultLewatBatas(ShuPeriode $periode, ?int $userId = null, bool $paksa = false): int
    {
        if (! $periode->isFinal()) {
            return 0;
        }

        if (! $paksa && ! $periode->lewatBatasPilihan()) {
            return 0;
        }

        // Hindari membuka DB::transaction + FOR UPDATE saat GET jika tidak ada lagi kandidat.
        $adaKandidat = ShuDetail::where('shu_periode_id', $periode->id)
            ->where('status_bayar', 'belum')
            ->where('pilihan_anggota', 'belum')
            ->where('shu_bersih', '>', 0)
            ->exists();

        if (! $adaKandidat) {
            return 0;
        }

        $jumlah = DB::transaction(function () use ($periode) {
            $kandidat = ShuDetail::where('shu_periode_id', $periode->id)
                ->where('status_bayar', 'belum')
                ->where('pilihan_anggota', 'belum')
                ->where('shu_bersih', '>', 0)
                ->with(['anggota.rekening' => fn ($q) => $q->orderByDesc('is_default')->orderBy('id')])
                ->lockForUpdate()
                ->get();

            if ($kandidat->isEmpty()) {
                return 0;
            }

            $waktu = now();
            foreach ($kandidat as $detail) {
                $rek = $detail->anggota?->rekening?->first();
                $detail->update([
                    'pilihan_anggota' => 'cairkan',
                    'pilihan_otomatis' => true,
                    'dipilih_pada' => $waktu,
                    'rekening_bank' => $rek?->nama_bank,
                    'rekening_nomor' => $rek?->no_rekening,
                    'rekening_atas_nama' => $rek?->atas_nama,
                ]);
            }

            return $kandidat->count();
        });

        if ($jumlah > 0) {
            AuditLog::catat(
                aksi: 'shu_default_cairkan_diterapkan',
                keterangan: "Penyaluran default Cairkan diterapkan otomatis untuk {$jumlah} anggota pada SHU {$periode->tahun_buku}.",
                dataBaru: ['shu_periode_id' => $periode->id, 'jumlah' => $jumlah, 'paksa' => $paksa],
                userId: $userId,
                tanpaAktor: ! $paksa && $userId === null,
            );
        }

        return $jumlah;
    }

    /**
     * Simpan pilihan penyaluran SHU oleh anggota dari Portal Dashboard:
     * - 'tabungkan': konversi non-kas langsung ke saldo RekeningTabungan aktif (otomatis lunas).
     * - 'cairkan': snapshot/simpan rekening bank tujuan ke antrean pencairan batch Bendahara.
     *
     * @param  array{mode?: string, rekening_id?: int|null, nama_bank?: string|null, no_rekening?: string|null, atas_nama?: string|null}|null  $rekening
     */
    public function pilihPenyaluranAnggota(
        ShuDetail $detail,
        Anggota $anggota,
        string $pilihan,
        ?array $rekening,
        int $userId,
    ): ShuDetail {
        if ((int) $detail->anggota_id !== (int) $anggota->id) {
            throw new RuntimeException('Anda tidak berhak memproses rincian SHU ini.');
        }

        if (! in_array($pilihan, ['cairkan', 'tabungkan'], true)) {
            throw new RuntimeException('Pilihan penyaluran SHU tidak valid.');
        }

        $detail->loadMissing('periode');
        $periode = $detail->periode;
        if (! $periode || ! $periode->isFinal()) {
            throw new RuntimeException('Periode SHU belum difinalisasi.');
        }

        if ((float) $detail->shu_bersih <= 0) {
            throw new RuntimeException('Nominal SHU bersih Rp 0 tidak perlu disalurkan.');
        }

        return DB::transaction(function () use ($detail, $anggota, $periode, $pilihan, $rekening, $userId) {
            $locked = ShuDetail::lockForUpdate()->findOrFail($detail->id);

            if ($locked->sudahDibayar()) {
                throw new RuntimeException('SHU Anda sudah disalurkan sehingga pilihan tidak dapat diubah.');
            }

            if ($pilihan === 'tabungkan') {
                $rekTabungan = RekeningTabungan::where('anggota_id', $anggota->id)
                    ->where('status', 'aktif')
                    ->lockForUpdate()
                    ->first();

                if (! $rekTabungan) {
                    throw new RuntimeException(
                        'Anda belum memiliki rekening tabungan aktif. Silakan buka rekening tabungan terlebih dahulu atau pilih Cairkan ke Rekening Bank.'
                    );
                }

                $nominal = (float) $locked->shu_bersih;
                $saldoSebelum = (float) $rekTabungan->saldo;
                $saldoSesudah = round($saldoSebelum + $nominal, 2);
                $tglStr = now()->toDateString();
                $noBukti = $this->penomoran->berikutnya(PenomoranDokumenService::JENIS_JNK, now());

                $trx = TabunganTransaksi::create([
                    'rekening_tabungan_id' => $rekTabungan->id,
                    'anggota_id' => $anggota->id,
                    'no_bukti' => $noBukti,
                    'jenis' => 'setor',
                    'kanal' => 'shu',
                    'nominal' => $nominal,
                    'saldo_sebelum' => $saldoSebelum,
                    'saldo_sesudah' => $saldoSesudah,
                    'tanggal' => $tglStr,
                    'keterangan' => "Konversi SHU Tahun Buku {$periode->tahun_buku} ({$rekTabungan->no_rekening})",
                    'jurnal_kas_id' => null,
                    'created_by' => $userId,
                ]);

                $rekTabungan->update(['saldo' => $saldoSesudah]);

                $locked->update([
                    'pilihan_anggota' => 'tabungkan',
                    'pilihan_otomatis' => false,
                    'dipilih_pada' => now(),
                    'rekening_bank' => null,
                    'rekening_nomor' => null,
                    'rekening_atas_nama' => null,
                    'status_bayar' => 'sudah',
                    'metode_penyaluran' => 'tabungan',
                    'dibayar_pada' => now(),
                    'tanggal_penyaluran' => $tglStr,
                    'dibayar_oleh' => $userId,
                    'tabungan_transaksi_id' => $trx->id,
                ]);

                AuditLog::catat(
                    aksi: 'shu_ditabungkan',
                    keterangan: "SHU {$periode->tahun_buku} {$anggota->nama} sebesar Rp ".number_format($nominal, 0, ',', '.')." masuk tabungan {$rekTabungan->no_rekening} ({$noBukti}).",
                    dataBaru: [
                        'shu_detail_id' => $locked->id,
                        'rekening_tabungan_id' => $rekTabungan->id,
                        'tabungan_transaksi_id' => $trx->id,
                        'saldo_sesudah' => $saldoSesudah,
                    ],
                    userId: $userId,
                );

                return $locked->refresh();
            }

            $dataRekening = $this->siapkanRekeningAnggota($anggota, $rekening ?? []);

            $locked->update([
                'pilihan_anggota' => 'cairkan',
                'pilihan_otomatis' => false,
                'dipilih_pada' => now(),
                'rekening_bank' => $dataRekening['nama_bank'],
                'rekening_nomor' => $dataRekening['no_rekening'],
                'rekening_atas_nama' => $dataRekening['atas_nama'],
            ]);

            AuditLog::catat(
                aksi: 'shu_pilihan_cairkan',
                keterangan: "SHU {$periode->tahun_buku} {$anggota->nama} dipilih cairkan ke {$dataRekening['nama_bank']} {$dataRekening['no_rekening']}.",
                dataBaru: [
                    'shu_detail_id' => $locked->id,
                    'rekening_bank' => $dataRekening['nama_bank'],
                    'rekening_nomor' => $dataRekening['no_rekening'],
                ],
                userId: $userId,
            );

            return $locked->refresh();
        });
    }

    /**
     * Pencairan kolektif (gelombang/batch) SHU anggota oleh Bendahara:
     * hanya mencatat 1 baris JurnalKas kolektif + menyimpan 1 bukti transfer opsional.
     *
     * @param  array<int, int|string>  $detailIds
     */
    public function cairkanBatch(
        ShuPeriode $periode,
        array $detailIds,
        string $akun,
        string $tanggal,
        ?UploadedFile $bukti,
        ?string $catatan,
        int $userId,
    ): ShuPencairanBatch {
        if (! $periode->isFinal()) {
            throw new RuntimeException('Periode SHU belum difinalisasi.');
        }

        if (! in_array($akun, ['bank', 'kas_kecil'], true)) {
            throw new RuntimeException("Sumber dana '{$akun}' tidak dikenal.");
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $detailIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            throw new RuntimeException('Pilih minimal satu anggota untuk dicairkan.');
        }

        $tglCair = Carbon::parse($tanggal)->startOfDay();
        $tglStr = $tglCair->toDateString();

        $fileMeta = null;
        if ($bukti !== null) {
            $path = Storage::disk('local')->putFile("shu/bukti-pencairan/{$periode->tahun_buku}", $bukti);
            if (! $path) {
                throw new RuntimeException('Gagal menyimpan bukti transfer pencairan.');
            }
            $fileMeta = [
                'path' => $path,
                'nama_asli' => $bukti->getClientOriginalName(),
                'mime' => $bukti->getMimeType() ?: 'application/octet-stream',
            ];
        }

        try {
            return DB::transaction(function () use ($periode, $ids, $akun, $tglStr, $fileMeta, $catatan, $userId) {
                $periodeLocked = ShuPeriode::lockForUpdate()->findOrFail($periode->id);
                if (! $periodeLocked->isFinal()) {
                    throw new RuntimeException('Periode SHU belum difinalisasi.');
                }

                $details = ShuDetail::where('shu_periode_id', $periodeLocked->id)
                    ->whereIn('id', $ids)
                    ->with(['anggota.rekening' => fn ($q) => $q->orderByDesc('is_default')->orderBy('id')])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($details->count() !== count($ids)) {
                    throw new RuntimeException('Sebagian rincian SHU yang dipilih tidak ditemukan pada periode ini.');
                }

                foreach ($details as $d) {
                    if ($d->sudahDibayar()) {
                        throw new RuntimeException("SHU atas nama {$d->anggota?->nama} sudah disalurkan sebelumnya.");
                    }
                    if ($d->pilihan_anggota === 'tabungkan') {
                        throw new RuntimeException("SHU atas nama {$d->anggota?->nama} memilih masuk tabungan dan tidak dapat dicairkan.");
                    }
                    if ((float) $d->shu_bersih <= 0) {
                        throw new RuntimeException("Nominal SHU bersih atas nama {$d->anggota?->nama} Rp 0.");
                    }
                }

                $urutan = ShuPencairanBatch::where('shu_periode_id', $periode->id)
                    ->lockForUpdate()
                    ->count() + 1;

                do {
                    $kodeBatch = sprintf('SHU-%d-B%02d', $periode->tahun_buku, $urutan);
                    $sudahAda = ShuPencairanBatch::where('kode_batch', $kodeBatch)->exists();
                    $urutan++;
                } while ($sudahAda);

                $jumlahAnggota = $details->count();
                $totalNominal = round((float) $details->sum('shu_bersih'), 2);
                $catatanBersih = $catatan ? trim($catatan) : null;

                $jurnal = $this->jurnalKas->catat(
                    tipe: 'keluar',
                    kategori: 'pembayaran_shu',
                    kantong: $akun,
                    jumlah: $totalNominal,
                    keterangan: "Pencairan SHU {$periode->tahun_buku} — {$kodeBatch} ({$jumlahAnggota} anggota)",
                    referensiId: $periode->id,
                    tanggal: $tglStr,
                    userId: $userId,
                    subJudul: $catatanBersih ?: "Pencairan massal {$jumlahAnggota} anggota",
                );

                $batch = ShuPencairanBatch::create([
                    'shu_periode_id' => $periode->id,
                    'kode_batch' => $kodeBatch,
                    'akun' => $akun,
                    'tanggal_cair' => $tglStr,
                    'jumlah_anggota' => $jumlahAnggota,
                    'total_nominal' => $totalNominal,
                    'bukti_path' => $fileMeta['path'] ?? null,
                    'bukti_nama_asli' => $fileMeta['nama_asli'] ?? null,
                    'bukti_mime' => $fileMeta['mime'] ?? null,
                    'catatan' => $catatanBersih,
                    'jurnal_id' => $jurnal->id,
                    'dicairkan_oleh' => $userId,
                ]);

                $metode = $akun === 'kas_kecil' ? 'tunai' : 'transfer';
                $waktu = now();

                foreach ($details as $d) {
                    $rekDefault = empty($d->rekening_nomor) ? $d->anggota?->rekening?->first() : null;
                    $d->update([
                        'pilihan_anggota' => 'cairkan',
                        'dipilih_pada' => $d->dipilih_pada ?? $waktu,
                        'rekening_bank' => $d->rekening_bank ?: $rekDefault?->nama_bank,
                        'rekening_nomor' => $d->rekening_nomor ?: $rekDefault?->no_rekening,
                        'rekening_atas_nama' => $d->rekening_atas_nama ?: $rekDefault?->atas_nama,
                        'status_bayar' => 'sudah',
                        'metode_penyaluran' => $metode,
                        'dibayar_pada' => $waktu,
                        'tanggal_penyaluran' => $tglStr,
                        'dibayar_oleh' => $userId,
                        'jurnal_id' => $jurnal->id,
                        'shu_pencairan_batch_id' => $batch->id,
                    ]);
                }

                AuditLog::catat(
                    aksi: 'shu_batch_dicairkan',
                    keterangan: "Pencairan SHU {$periode->tahun_buku} {$kodeBatch} ({$jumlahAnggota} anggota) sebesar Rp ".number_format($totalNominal, 0, ',', '.')." via {$akun}.",
                    dataBaru: [
                        'shu_periode_id' => $periode->id,
                        'shu_pencairan_batch_id' => $batch->id,
                        'kode_batch' => $kodeBatch,
                        'jumlah_anggota' => $jumlahAnggota,
                        'total_nominal' => $totalNominal,
                        'jurnal_id' => $jurnal->id,
                    ],
                    userId: $userId,
                );

                return $batch->refresh();
            });
        } catch (\Throwable $e) {
            if ($fileMeta && ! empty($fileMeta['path'])) {
                Storage::disk('local')->delete($fileMeta['path']);
            }
            throw $e;
        }
    }

    /** Bayar SHU satu anggota tunai/transfer via JurnalKas (periode harus final). */
    public function bayarDetail(ShuDetail $detail, string $akun, string $tanggal, int $userId): ShuDetail
    {
        if (! in_array($akun, ['bank', 'kas_kecil'], true)) {
            throw new RuntimeException("Sumber dana '{$akun}' tidak dikenal.");
        }

        $tglStr = Carbon::parse($tanggal)->format('Y-m-d');

        return DB::transaction(function () use ($detail, $akun, $tglStr, $userId) {
            $detailLocked = ShuDetail::with(['periode', 'anggota'])
                ->lockForUpdate()
                ->findOrFail($detail->id);
            $periode = $detailLocked->periode;

            if (! $periode->isFinal()) {
                throw new RuntimeException('Periode SHU belum difinalisasi.');
            }
            if ($detailLocked->sudahDibayar()) {
                throw new RuntimeException('SHU anggota ini sudah dibayar.');
            }

            $bersih = (float) $detailLocked->shu_bersih;
            $jurnalId = null;

            if ($bersih > 0) {
                $jurnal = $this->jurnalKas->catat(
                    tipe: 'keluar',
                    kategori: 'pembayaran_shu',
                    kantong: $akun,
                    jumlah: $bersih,
                    keterangan: "Pembayaran SHU {$periode->tahun_buku} — {$detailLocked->anggota->nama}",
                    referensiId: $detailLocked->id,
                    tanggal: $tglStr,
                    userId: $userId,
                );
                $jurnalId = $jurnal->id;
            }

            $detailLocked->update([
                'pilihan_anggota' => $detailLocked->pilihan_anggota === 'belum' ? 'cairkan' : $detailLocked->pilihan_anggota,
                'dipilih_pada' => $detailLocked->dipilih_pada ?? now(),
                'status_bayar' => 'sudah',
                'metode_penyaluran' => $akun === 'kas_kecil' ? 'tunai' : 'transfer',
                'dibayar_pada' => now(),
                'tanggal_penyaluran' => $tglStr,
                'dibayar_oleh' => $userId,
                'jurnal_id' => $jurnalId,
            ]);

            AuditLog::catat(
                aksi: 'shu_dibayar',
                keterangan: "SHU {$periode->tahun_buku} {$detailLocked->anggota->nama} dibayar: ".number_format($bersih, 0, ',', '.')." via {$akun}",
                dataBaru: ['shu_detail_id' => $detailLocked->id, 'jurnal_id' => $jurnalId],
                userId: $userId,
            );

            return $detailLocked->refresh();
        });
    }

    /** Bayar massal seluruh rincian belum bayar (periode final). Return jumlah terbayar. */
    public function bayarSemua(ShuPeriode $periode, string $akun, string $tanggal, int $userId): int
    {
        if (! $periode->isFinal()) {
            throw new RuntimeException('Periode SHU belum difinalisasi.');
        }

        $n = 0;
        ShuDetail::with('anggota')
            ->where('shu_periode_id', $periode->id)
            ->where('status_bayar', 'belum')
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use ($akun, $tanggal, $userId, &$n) {
                foreach ($chunk as $detail) {
                    $this->bayarDetail($detail, $akun, $tanggal, $userId);
                    $n++;
                }
            });

        return $n;
    }

    /**
     * Sinkronisasi komponen SHU yang dibayarkan kasnya (non-anggota).
     * Cadangan dikecualikan karena memupuk modal sendiri (uang mengendap di kas koperasi).
     */
    public function syncPembayaranKomponen(ShuPeriode $periode): Collection
    {
        $periode->loadMissing('customKomponen');
        $komponen = $periode->nominalKomponen();

        $rincianPengurus = $periode->pengurus_rincian ?? [];
        $totalPengurusRiil = ! empty($rincianPengurus) ? (float) collect($rincianPengurus)->sum('nominal') : 0.0;
        $nominalPengurus = $totalPengurusRiil > 0 ? $totalPengurusRiil : (float) ($komponen['pengurus'] ?? 0);

        $rincianPengawas = $periode->pengawas_rincian ?? [];
        $totalPengawasRiil = ! empty($rincianPengawas) ? (float) collect($rincianPengawas)->sum('nominal') : 0.0;
        $nominalPengawas = $totalPengawasRiil > 0 ? $totalPengawasRiil : (float) ($komponen['pengawas'] ?? 0);

        $target = [
            'pengurus' => [
                'nama' => 'Jasa Pengurus Koperasi',
                'nominal' => $nominalPengurus,
                'rincian' => $rincianPengurus,
            ],
            'pengawas' => [
                'nama' => 'Jasa Pengawas',
                'nominal' => $nominalPengawas,
                'rincian' => $rincianPengawas,
            ],
            'pendidikan' => [
                'nama' => 'Dana Pendidikan',
                'nominal' => (float) ($komponen['pendidikan'] ?? 0),
                'rincian' => null,
            ],
            'sosial' => [
                'nama' => 'Dana Sosial',
                'nominal' => (float) ($komponen['sosial'] ?? 0),
                'rincian' => null,
            ],
            'wilker' => [
                'nama' => 'Dana Wilayah Kerja',
                'nominal' => (float) ($komponen['wilker'] ?? 0),
                'rincian' => null,
            ],
        ];

        foreach ($periode->customKomponen as $c) {
            $target[$c->slug] = [
                'nama' => $c->label,
                'nominal' => (float) ($komponen[$c->slug] ?? 0),
                'rincian' => null,
            ];
        }

        $existing = $periode->pembayaranKomponen()->orderBy('id')->get()->keyBy('kode_komponen');

        $hapusIds = [];
        $updates = [];
        $creates = [];

        foreach ($existing as $kode => $row) {
            if (! isset($target[$kode]) && $row->status_bayar !== 'sudah') {
                $hapusIds[] = $row->id;
            }
        }

        foreach ($target as $kode => $data) {
            if ($data['nominal'] <= 0 && ! isset($existing[$kode])) {
                continue;
            }

            if (isset($existing[$kode])) {
                $row = $existing[$kode];
                if ($row->status_bayar !== 'sudah') {
                    $berubah = $row->nama_komponen !== $data['nama']
                        || round((float) $row->nominal, 2) !== round((float) $data['nominal'], 2)
                        || ($row->rincian ?? null) != $data['rincian'];

                    if ($berubah) {
                        $updates[] = ['row' => $row, 'data' => $data];
                    }
                }
            } else {
                $creates[] = [
                    'kode_komponen' => $kode,
                    'nama_komponen' => $data['nama'],
                    'nominal' => $data['nominal'],
                    'status_bayar' => 'belum',
                    'rincian' => $data['rincian'],
                ];
            }
        }

        if ($hapusIds === [] && $updates === [] && $creates === []) {
            return $existing->values();
        }

        DB::transaction(function () use ($periode, $hapusIds, $updates, $creates) {
            if ($hapusIds !== []) {
                ShuKomponenPembayaran::whereIn('id', $hapusIds)->delete();
            }

            foreach ($updates as $u) {
                $u['row']->update([
                    'nama_komponen' => $u['data']['nama'],
                    'nominal' => $u['data']['nominal'],
                    'rincian' => $u['data']['rincian'],
                ]);
            }

            foreach ($creates as $create) {
                $periode->pembayaranKomponen()->create($create);
            }
        });

        return $periode->pembayaranKomponen()->orderBy('id')->get();
    }

    public function daftarPembayaranKomponen(ShuPeriode $periode): array
    {
        $list = $this->syncPembayaranKomponen($periode);

        return $list->map(fn ($k) => [
            'id' => $k->id,
            'kode_komponen' => $k->kode_komponen,
            'nama_komponen' => $k->nama_komponen,
            'nominal' => (float) $k->nominal,
            'status_bayar' => $k->status_bayar,
            'tanggal_bayar' => $k->tanggal_bayar?->format('Y-m-d'),
            'dibayar_pada' => $k->dibayar_pada?->format('d M Y H:i'),
            'akun' => $k->akun,
            'jurnal_id' => $k->jurnal_id,
            'rincian' => $k->rincian ?? [],
        ])->all();
    }

    /** Bayar satu komponen alokasi SHU non-anggota tunai/transfer via JurnalKas (periode harus final). */
    public function bayarKomponen(ShuKomponenPembayaran $bayar, string $akun, string $tanggal, int $userId): ShuKomponenPembayaran
    {
        if (! in_array($akun, ['bank', 'kas_kecil'], true)) {
            throw new RuntimeException("Sumber dana '{$akun}' tidak dikenal.");
        }

        $tglStr = Carbon::parse($tanggal)->format('Y-m-d');

        return DB::transaction(function () use ($bayar, $akun, $tglStr, $userId) {
            $bayarLocked = ShuKomponenPembayaran::with('periode')
                ->lockForUpdate()
                ->findOrFail($bayar->id);
            $periode = $bayarLocked->periode;

            if (! $periode->isFinal()) {
                throw new RuntimeException('Periode SHU belum difinalisasi.');
            }
            if ($bayarLocked->sudahDibayar()) {
                throw new RuntimeException("Komponen '{$bayarLocked->nama_komponen}' sudah dibayar.");
            }
            $nominal = (float) $bayarLocked->nominal;
            if ($nominal <= 0) {
                throw new RuntimeException("Nominal '{$bayarLocked->nama_komponen}' Rp 0.");
            }

            $subJudul = null;
            if (! empty($bayarLocked->rincian) && is_array($bayarLocked->rincian)) {
                $teks = collect($bayarLocked->rincian)->map(function ($r) {
                    $nama = trim((string) ($r['nama'] ?? ''));
                    $jabatan = trim((string) ($r['jabatan'] ?? ''));
                    $nom = (float) ($r['nominal'] ?? 0);
                    $label = $nama.($jabatan !== '' ? " ({$jabatan})" : '');

                    return $label.': Rp '.number_format($nom, 0, ',', '.');
                })->filter()->implode(' • ');
                $subJudul = mb_substr($teks, 0, 255);
            }

            $jurnal = $this->jurnalKas->catat(
                tipe: 'keluar',
                kategori: 'pembayaran_shu',
                kantong: $akun,
                jumlah: $nominal,
                keterangan: "Pembayaran SHU {$periode->tahun_buku} — {$bayarLocked->nama_komponen}",
                referensiId: $bayarLocked->id,
                tanggal: $tglStr,
                userId: $userId,
                subJudul: $subJudul ?: null,
            );

            $bayarLocked->update([
                'status_bayar' => 'sudah',
                'tanggal_bayar' => $tglStr,
                'dibayar_pada' => now(),
                'dibayar_oleh' => $userId,
                'jurnal_id' => $jurnal->id,
                'akun' => $akun,
            ]);

            AuditLog::catat(
                aksi: 'shu_komponen_dibayar',
                keterangan: "SHU {$periode->tahun_buku} {$bayarLocked->nama_komponen} dibayar: ".number_format($nominal, 0, ',', '.')." via {$akun}",
                dataBaru: ['shu_komponen_pembayaran_id' => $bayarLocked->id, 'jurnal_id' => $jurnal->id],
                userId: $userId,
            );

            return $bayarLocked->refresh();
        });
    }

    /** Bayar massal seluruh komponen belum bayar (periode final). Return jumlah terbayar. */
    public function bayarSemuaKomponen(ShuPeriode $periode, string $akun, string $tanggal, int $userId): int
    {
        if (! $periode->isFinal()) {
            throw new RuntimeException('Periode SHU belum difinalisasi.');
        }

        $this->syncPembayaranKomponen($periode);

        $komponens = $periode->pembayaranKomponen()
            ->with('periode')
            ->where('status_bayar', 'belum')
            ->where('nominal', '>', 0)
            ->orderBy('id')
            ->get();

        $count = 0;
        foreach ($komponens as $k) {
            $this->bayarKomponen($k, $akun, $tanggal, $userId);
            $count++;
        }

        return $count;
    }

    /** Ajukan draft sebagai bahan meeting: dikunci seperti final. */
    public function ajukan(ShuPeriode $periode, int $userId): ShuPeriode
    {
        $this->wajibDraft($periode);

        if ($periode->detail()->count() === 0) {
            throw new RuntimeException('Hitung dulu rincian anggota sebelum diajukan.');
        }

        $periode->update([
            'status' => 'diajukan',
            'diajukan_by' => $userId,
            'diajukan_at' => now(),
        ]);

        AuditLog::catat(
            aksi: 'shu_diajukan',
            keterangan: "SHU {$periode->tahun_buku} diajukan untuk dibahas.",
            dataBaru: ['shu_periode_id' => $periode->id],
            userId: $userId,
        );

        return $periode->refresh();
    }

    /** Kembalikan bahan meeting ke draft untuk revisi. */
    public function kembalikanKeDraft(ShuPeriode $periode, int $userId): ShuPeriode
    {
        if (! $periode->isDiajukan()) {
            throw new RuntimeException('Hanya periode Diajukan yang bisa dikembalikan ke draft.');
        }

        $periode->update([
            'status' => 'draft',
            'diajukan_by' => null,
            'diajukan_at' => null,
        ]);

        AuditLog::catat(
            aksi: 'shu_dikembalikan',
            keterangan: "SHU {$periode->tahun_buku} dikembalikan ke draft (revisi).",
            dataBaru: ['shu_periode_id' => $periode->id],
            userId: $userId,
        );

        return $periode->refresh();
    }

    private function wajibDraft(ShuPeriode $periode): void
    {
        if (! $periode->bisaDiubah()) {
            throw new RuntimeException('Periode SHU sudah diajukan/final, tidak bisa diubah.');
        }
    }

    /**
     * Validasi 8 bawaan (permanen, tak bisa dihapus) + N custom, total 100%.
     * Return [persenBawaan, customNormal].
     */
    private function normalkanPersenDanCustom(array $persen, ?array $custom): array
    {
        $kolom = array_values(ShuPeriode::KOMPONEN);
        $hasil = [];
        foreach ($kolom as $k) {
            $hasil[$k] = round((float) ($persen[$k] ?? 0), 4);
        }
        foreach ($hasil as $v) {
            if ($v < 0) {
                throw new RuntimeException('Persentase tidak boleh negatif.');
            }
        }

        $custom = $this->normalkanCustom($custom ?? []);
        $totalCustom = array_sum(array_column($custom, 'persen'));
        if (abs(array_sum($hasil) + $totalCustom - 1.0) > 0.0001) {
            throw new RuntimeException('Total persentase 8 komponen + tambahan harus 100%.');
        }

        return [$hasil, $custom];
    }

    /**
     * Validasi komponen tambahan. 8 bawaan dilindungi: slug custom yang
     * tabrakan ditolak. Return [{slug, label, persen}].
     */
    private function normalkanCustom(array $custom): array
    {
        $hasil = [];
        $slugTerpakai = [];
        $labelTerpakai = [];
        foreach (array_values($custom) as $i => $r) {
            if (! is_array($r)) {
                throw new RuntimeException('Format komponen tambahan tidak valid.');
            }
            $label = trim((string) ($r['label'] ?? ''));
            if ($label === '') {
                throw new RuntimeException('Nama komponen tambahan wajib diisi.');
            }
            if (mb_strlen($label) > 100) {
                throw new RuntimeException("Nama komponen '{$label}' maksimal 100 karakter.");
            }
            $persen = round((float) ($r['persen'] ?? 0), 4);
            if ($persen < 0 || $persen > 1) {
                throw new RuntimeException("Persentase '{$label}' harus 0–100%.");
            }
            // Nol persen = diabaikan (tidak disimpan) agar daftar tetap bersih.
            if ($persen <= 0) {
                continue;
            }
            $slug = $this->slugKomponen($label);
            if (in_array($slug, ShuPeriode::KUNCI_BAWAAN, true)) {
                throw new RuntimeException("Nama '{$label}' menyerupai komponen bawaan, gunakan nama lain.");
            }
            $kunciLabel = mb_strtolower($label);
            if (isset($slugTerpakai[$slug]) || isset($labelTerpakai[$kunciLabel])) {
                throw new RuntimeException("Komponen tambahan '{$label}' duplikat.");
            }
            $slugTerpakai[$slug] = true;
            $labelTerpakai[$kunciLabel] = true;
            $hasil[] = ['slug' => $slug, 'label' => $label, 'persen' => $persen];
        }
        if (count($hasil) > 20) {
            throw new RuntimeException('Maksimal 20 komponen tambahan per periode.');
        }

        return $hasil;
    }

    private function slugKomponen(string $label): string
    {
        $slug = mb_strtolower(trim($label));
        $slug = (string) preg_replace('/[^a-z0-9]+/u', '_', $slug);
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'komponen';
        }

        return mb_substr($slug, 0, 50);
    }

    /** Sync tabel custom: tambah/update baru, hapus yang tidak ada di daftar. */
    private function sinkronCustom(ShuPeriode $periode, array $custom): void
    {
        $slugs = array_column($custom, 'slug');
        $periode->customKomponen()->whereNotIn('slug', $slugs)->delete();
        foreach ($custom as $r) {
            $periode->customKomponen()->updateOrCreate(
                ['slug' => $r['slug']],
                ['label' => $r['label'], 'persen' => $r['persen']]
            );
        }
    }

    /** Pengurus wajib dipilih dari anggota (disnapshot namanya); jabatan teks bebas. */
    private function normalkanRincianPengurus(?array $rincian): ?array
    {
        if ($rincian === null) {
            return null;
        }
        $hasil = [];
        foreach ($rincian as $r) {
            // Baris lama (teks bebas tanpa anggota_id) tetap terbaca apa adanya.
            if (empty($r['anggota_id'])) {
                if (trim((string) ($r['nama'] ?? '')) === '') {
                    continue;
                }
                $hasil[] = [
                    'anggota_id' => null,
                    'nama' => trim((string) $r['nama']),
                    'jabatan' => trim((string) ($r['jabatan'] ?? '')),
                    'nominal' => (float) ($r['nominal'] ?? 0),
                ];

                continue;
            }
            $anggota = Anggota::find($r['anggota_id']);
            if (! $anggota) {
                throw new RuntimeException('Anggota pengurus tidak ditemukan.');
            }
            $nominal = (float) ($r['nominal'] ?? 0);
            if ($nominal <= 0) {
                continue;
            }
            $hasil[] = [
                'anggota_id' => $anggota->id,
                'nama' => $anggota->nama,
                'jabatan' => trim((string) ($r['jabatan'] ?? '')),
                'nominal' => $nominal,
            ];
        }

        return $hasil;
    }

    private function siapkanRekeningAnggota(Anggota $anggota, array $rekening): array
    {
        $mode = $rekening['mode'] ?? '';

        if ($mode === 'tersimpan') {
            $id = (int) ($rekening['rekening_id'] ?? 0);
            $r = RekeningAnggota::where('anggota_id', $anggota->id)->find($id);
            if (! $r) {
                throw new RuntimeException('Rekening tujuan yang dipilih tidak ditemukan.');
            }

            return [
                'nama_bank' => $r->nama_bank,
                'no_rekening' => $r->no_rekening,
                'atas_nama' => $r->atas_nama,
            ];
        }

        if ($mode === 'baru') {
            $namaBank = trim((string) ($rekening['nama_bank'] ?? ''));
            $noRekening = trim((string) ($rekening['no_rekening'] ?? ''));
            $atasNama = trim((string) ($rekening['atas_nama'] ?? ''));

            if ($namaBank === '' || $noRekening === '' || $atasNama === '') {
                throw new RuntimeException('Nama bank, nomor rekening, dan nama pemilik rekening wajib diisi.');
            }

            $jumlahRekening = RekeningAnggota::where('anggota_id', $anggota->id)->count();
            $rekeningBaru = RekeningAnggota::create([
                'anggota_id' => $anggota->id,
                'nama_bank' => $namaBank,
                'no_rekening' => $noRekening,
                'atas_nama' => $atasNama,
                'is_default' => $jumlahRekening === 0,
            ]);

            return [
                'nama_bank' => $rekeningBaru->nama_bank,
                'no_rekening' => $rekeningBaru->no_rekening,
                'atas_nama' => $rekeningBaru->atas_nama,
            ];
        }

        throw new RuntimeException('Silakan pilih atau isi rekening bank tujuan terlebih dahulu.');
    }

    private function normalkanRincian(?array $rincian): ?array
    {
        if ($rincian === null) {
            return null;
        }
        $hasil = [];
        foreach ($rincian as $r) {
            $nama = trim((string) ($r['nama'] ?? ''));
            $nominal = (float) ($r['nominal'] ?? 0);
            if ($nama === '' || $nominal <= 0) {
                continue;
            }
            $hasil[] = ['nama' => $nama, 'nominal' => $nominal];
        }

        return $hasil;
    }
}
