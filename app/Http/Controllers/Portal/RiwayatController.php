<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Angsuran;
use App\Models\ShuDetail;
use App\Models\ShuPeriode;
use App\Services\Keuangan\ShuService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RiwayatController extends Controller
{
    public function index(Request $request): Response
    {
        $anggota = auth()->user()->anggota;

        $daftarPinjaman = $anggota->pinjaman()
            ->with(['angsuran', 'pengajuanPercepatan.angsuranBaru'])
            ->latest('tanggal_pengajuan')
            ->get();

        // Preload jadwal lama angsuran per pengajuan aktif (ganti query per $pp di map)
        $semuaPpAktifIds = $daftarPinjaman->pluck('pengajuanPercepatan')->flatten()
            ->where('status', 'aktif')->pluck('id')->unique()->values();
        $jadwalLamaMap = $semuaPpAktifIds->isEmpty()
            ? collect()
            : Angsuran::whereIn('pengajuan_percepatan_id', $semuaPpAktifIds)
                ->orderBy('cicilan_ke')
                ->get()
                ->groupBy('pengajuan_percepatan_id');

        $hariIni = now()->startOfDay();

        $pinjaman = $daftarPinjaman
            ->map(function ($p) use ($jadwalLamaMap, $hariIni) {
                $jadwalAktif = $p->jadwalAktif()->values();
                $angsuranLunas = $jadwalAktif->where('status', 'lunas');
                $angsuranBelum = $jadwalAktif->where('status', 'belum_bayar');
                $sisaTagihan = round((float) $angsuranBelum->sum('total_bayar'), 2);
                $totalTerbayar = round((float) $angsuranLunas->sum('total_bayar'), 2);
                $jumlahTerlambat = $p->status === 'aktif'
                    ? $angsuranBelum->filter(fn ($a) => $a->tanggal_jatuh_tempo && $a->tanggal_jatuh_tempo->lt($hariIni))->count()
                    : 0;
                $cicilanBerikutnya = $p->status === 'aktif'
                    ? $angsuranBelum->sortBy('cicilan_ke')->first()
                    : null;

                return [
                    'id' => $p->id,
                    'nomor_dokumen' => $p->nomor_dokumen,
                    'nominal' => (float) $p->nominal,
                    'tenor_bulan' => $p->tenor_bulan,
                    'persentase_bunga' => (float) $p->persentase_bunga,
                    'nominal_diminta' => (float) ($p->nominal_diminta ?? $p->nominal),
                    'tenor_diminta' => $p->tenor_diminta ?? $p->tenor_bulan,
                    'nominal_disetujui_bendahara' => $p->nominal_disetujui_bendahara !== null ? (float) $p->nominal_disetujui_bendahara : null,
                    'tenor_disetujui_bendahara' => $p->tenor_disetujui_bendahara,
                    'nominal_disetujui' => $p->nominal_disetujui !== null ? (float) $p->nominal_disetujui : null,
                    'tenor_disetujui' => $p->tenor_disetujui,
                    'status' => $p->status,
                    'tanggal_pengajuan' => $p->tanggal_pengajuan->format('d M Y'),
                    'tanggal_pencairan' => $p->tanggal_pencairan?->format('d M Y'),
                    'disetujui_ketua_pada' => $p->disetujui_ketua_pada?->format('d M Y'),
                    'dibatalkan_pada' => $p->dibatalkan_pada?->format('d M Y, H:i'),
                    'alasan_batal' => $p->alasan_batal,
                    'jumlah_edit' => (int) $p->jumlah_edit,
                    'bukti_pencairan_url' => $p->bukti_pencairan_path ? route('pinjaman.bukti-pencairan', $p->id) : null,
                    'keperluan' => $p->keperluan,
                    'rekening' => [
                        'bank' => $p->snapshot_bank,
                        'no_rekening' => $p->snapshot_no_rekening,
                        'atas_nama' => $p->snapshot_atas_nama,
                    ],
                    'catatan_admin' => $p->catatan_admin,
                    'catatan_bendahara' => $p->catatan_bendahara,
                    'catatan_ketua' => $p->catatan_ketua,
                    'catatan_pencairan' => $p->catatan_pencairan,
                    'lunas_cicilan' => $angsuranLunas->count(),
                    'total_cicilan' => $jadwalAktif->count(),
                    'sisa_tagihan' => $sisaTagihan,
                    'total_terbayar' => $totalTerbayar,
                    'jumlah_terlambat' => $jumlahTerlambat,
                    'cicilan_berikutnya' => $cicilanBerikutnya ? [
                        'cicilan_ke' => $cicilanBerikutnya->cicilan_ke,
                        'total_bayar' => (float) $cicilanBerikutnya->total_bayar,
                        'tanggal_jatuh_tempo' => $cicilanBerikutnya->tanggal_jatuh_tempo->format('d M Y'),
                        'terlambat' => $cicilanBerikutnya->tanggal_jatuh_tempo->lt($hariIni),
                    ] : null,
                    'angsuran' => $jadwalAktif->map(fn ($a) => [
                        'cicilan_ke' => $a->cicilan_ke,
                        'nominal_pokok' => (float) $a->nominal_pokok,
                        'nominal_bunga' => (float) $a->nominal_bunga,
                        'total_bayar' => (float) $a->total_bayar,
                        'status' => $a->status,
                        'terlambat' => $p->status === 'aktif'
                            && $a->status === 'belum_bayar'
                            && $a->tanggal_jatuh_tempo !== null
                            && $a->tanggal_jatuh_tempo->lt($hariIni),
                        'tanggal_jatuh_tempo' => $a->tanggal_jatuh_tempo->format('d M Y'),
                        'tanggal_konfirmasi_bayar' => $a->tanggal_konfirmasi_bayar?->format('d M Y'),
                    ]),
                    'riwayatPerubahan' => $p->pengajuanPercepatan->where('status', 'aktif')->map(fn ($pp) => [
                        'tipe' => match ($pp->tipe) {
                            'percepat' => 'Percepat Pelunasan',
                            'perpanjang' => 'Perpanjang Tenor',
                            default => 'Lunas Sekarang',
                        },
                        'tenor_lama' => $pp->tenor_lama,
                        'tenor_baru' => $pp->tenor_baru,
                        'bulan_berlaku' => $pp->bulan_berlaku === 'bulan_ini' ? 'Bulan Ini' : 'Bulan Depan',
                        'tanggal' => $pp->updated_at->format('d M Y'),
                        'jadwalLama' => ($jadwalLamaMap[$pp->id] ?? collect())
                            ->map(fn ($a) => ['cicilan_ke' => $a->cicilan_ke, 'total_bayar' => (float) $a->total_bayar, 'status' => $a->status])
                            ->values(),
                    ])->values(),
                ];
            });

        $bulanFilter = $request->input('bulan');

        $semuaSimpanan = $anggota->simpanan()
            ->whereIn('jenis', ['wajib', 'pokok'])
            ->latest('tanggal_input')
            ->latest('id')
            ->get();

        $simpanan = $semuaSimpanan->map(fn ($s) => [
            'id' => $s->id,
            'jenis' => $s->jenis,
            'jumlah' => (float) $s->jumlah,
            'bulan_periode' => $s->bulan_periode,
            'tanggal_input' => $s->tanggal_input->format('d M Y'),
        ])->values();

        $daftarBulanTersedia = $semuaSimpanan
            ->pluck('bulan_periode')
            ->filter()
            ->unique()
            ->sortDesc()
            ->values();

        // Ringkasan dihitung dari koleksi yang sudah dimuat (0 query tambahan)
        $totalPinjamanDiajukan = $daftarPinjaman->count();
        $totalPinjamanLunas = $daftarPinjaman->where('status', 'lunas')->count();
        $totalPinjamanAktif = $daftarPinjaman->where('status', 'aktif')->count();
        $sisaPinjamanAktif = round((float) $pinjaman->where('status', 'aktif')->sum('sisa_tagihan'), 2);
        $totalSimpananPokok = round((float) $semuaSimpanan->where('jenis', 'pokok')->sum('jumlah'), 2);
        $totalSimpananWajib = round((float) $semuaSimpanan->where('jenis', 'wajib')->sum('jumlah'), 2);
        $totalSimpananTerkumpul = round($totalSimpananPokok + $totalSimpananWajib, 2);

        $rekeningTabungan = $anggota->rekeningTabungan()
            ->whereIn('status', ['aktif', 'diajukan', 'ditutup'])
            ->orderByRaw("CASE status WHEN 'aktif' THEN 1 WHEN 'diajukan' THEN 2 ELSE 3 END")
            ->latest('id')
            ->first();

        $tabunganTransaksi = collect();
        $tabunganBunga = collect();
        $saldoTabungan = 0.0;
        $totalBungaTabungan = 0.0;

        if ($rekeningTabungan) {
            $saldoTabungan = (float) $rekeningTabungan->saldo;
            $tabunganTransaksi = $rekeningTabungan->transaksi()
                ->latest('tanggal')
                ->latest('id')
                ->get()
                ->map(fn ($t) => [
                    'id' => $t->id,
                    'no_bukti' => $t->no_bukti,
                    'jenis' => $t->jenis,
                    'kanal' => $t->kanal,
                    'is_kredit' => $t->isKredit(),
                    'nominal' => (float) $t->nominal,
                    'saldo_sesudah' => (float) $t->saldo_sesudah,
                    'suku_bunga_snapshot' => $t->suku_bunga_snapshot !== null ? (float) $t->suku_bunga_snapshot : null,
                    'tanggal' => $t->tanggal?->format('d M Y'),
                    'keterangan' => $t->keterangan,
                    'dibatalkan_pada' => $t->dibatalkan_pada?->format('d M Y H:i'),
                    'bukti_url' => $t->bukti_path ? route('tabungan.bukti.transaksi', $t->id) : null,
                ]);

            $tabunganBunga = $rekeningTabungan->bungaPeriode()
                ->orderByDesc('periode')
                ->get()
                ->map(fn ($b) => [
                    'id' => $b->id,
                    'periode' => $b->periode,
                    'suku_bunga_snapshot' => (float) $b->suku_bunga_snapshot,
                    'saldo_dasar' => (float) $b->saldo_dasar,
                    'jumlah_hari' => (int) $b->jumlah_hari,
                    'bunga_bersih' => (float) $b->bunga_bersih,
                ]);
            $totalBungaTabungan = (float) $tabunganBunga->sum('bunga_bersih');
        }

        $riwayatShuDetails = ShuDetail::query()
            ->where('anggota_id', $anggota->id)
            ->where('shu_bersih', '>', 0)
            ->whereHas('periode', fn ($q) => $q->where('status', 'final'))
            ->with(['periode', 'batch'])
            ->orderByDesc(
                ShuPeriode::select('tahun_buku')
                    ->whereColumn('shu_periode.id', 'shu_detail.shu_periode_id')
                    ->limit(1)
            )
            ->get();

        foreach ($riwayatShuDetails as $detail) {
            if ($detail->pilihan_anggota === 'belum' && $detail->periode?->lewatBatasPilihan()) {
                app(ShuService::class)->terapkanDefaultLewatBatas($detail->periode);
                $detail->refresh();
            }
        }

        $riwayatShu = $riwayatShuDetails->map(fn (ShuDetail $d) => [
            'detail_id' => $d->id,
            'tahun_buku' => (int) $d->periode->tahun_buku,
            'shu_modal' => (float) $d->shu_modal,
            'shu_transaksi' => (float) $d->shu_transaksi,
            'shu_bruto' => (float) $d->shu_bruto,
            'shu_bersih' => (float) $d->shu_bersih,
            'pilihan_anggota' => $d->pilihan_anggota,
            'pilihan_otomatis' => (bool) $d->pilihan_otomatis,
            'dipilih_pada' => $d->dipilih_pada?->locale('id')->translatedFormat('d F Y'),
            'status_bayar' => $d->status_bayar,
            'metode_penyaluran' => $d->metode_penyaluran,
            'tanggal_penyaluran' => $d->tanggal_penyaluran?->locale('id')->translatedFormat('d F Y'),
            'rekening_bank' => $d->rekening_bank,
            'rekening_nomor' => $d->rekening_nomor,
            'rekening_atas_nama' => $d->rekening_atas_nama,
            'kode_batch' => $d->batch?->kode_batch,
            'batas_pilihan_at' => $d->periode->batas_pilihan_at?->format('Y-m-d'),
            'batas_pilihan_label' => $d->periode->batas_pilihan_at?->locale('id')->translatedFormat('d F Y'),
            'lewat_batas_pilihan' => $d->periode->lewatBatasPilihan(),
        ])->values();

        $rekeningTersimpan = $anggota->rekening()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['id', 'nama_bank', 'no_rekening', 'atas_nama', 'is_default']);

        return Inertia::render('Portal/Riwayat', [
            'pinjaman' => $pinjaman,
            'simpanan' => $simpanan,
            'tabunganRekening' => $rekeningTabungan ? [
                'no_rekening' => $rekeningTabungan->no_rekening,
                'status' => $rekeningTabungan->status,
                'saldo' => $saldoTabungan,
            ] : null,
            'tabunganTransaksi' => $tabunganTransaksi,
            'tabunganBunga' => $tabunganBunga,
            'riwayatShu' => $riwayatShu,
            'rekeningTersimpan' => $rekeningTersimpan,
            'userHasPin' => (bool) auth()->user()->hasPin(),
            'tabAwal' => $request->query('tab'),
            'daftarBulanTersedia' => $daftarBulanTersedia,
            'bulanFilter' => $bulanFilter,
            'ringkasan' => [
                'total_pinjaman_diajukan' => $totalPinjamanDiajukan,
                'total_pinjaman_lunas' => $totalPinjamanLunas,
                'total_pinjaman_aktif' => $totalPinjamanAktif,
                'sisa_pinjaman_aktif' => $sisaPinjamanAktif,
                'total_simpanan_pokok' => $totalSimpananPokok,
                'total_simpanan_wajib' => $totalSimpananWajib,
                'total_simpanan_terkumpul' => $totalSimpananTerkumpul,
                'saldo_tabungan' => $saldoTabungan,
                'total_bunga_tabungan' => $totalBungaTabungan,
                'total_shu_diterima' => round((float) $riwayatShu->where('status_bayar', 'sudah')->sum('shu_bersih'), 2),
                'total_shu_semua' => round((float) $riwayatShu->sum('shu_bersih'), 2),
                'jumlah_periode_shu' => $riwayatShu->count(),
            ],
        ]);
    }
}
