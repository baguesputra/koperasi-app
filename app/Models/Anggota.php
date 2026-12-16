<?php

namespace App\Models;

use App\Helpers\TerbilangHelper;
use App\Services\Tabungan\PerhitunganBungaTabunganService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class Anggota extends Model
{
    use HasFactory;

    protected $table = 'anggota';

    protected $fillable = [
        'user_id',
        'gate_id',
        'gate_synced_at',
        'gate_miss_count',
        'perusahaan_id',
        'departemen_id',
        'divisi_id',
        'jabatan_id',
        'no_anggota',
        'no_karyawan',
        'no_ktp',
        'nama',
        'cabang',
        'unit_bisnis',
        'department',
        'divisi',
        'jabatan',
        'tanggal_mulai_kerja',
        'tanggal_jadi_anggota',
        'status',
        'tanggal_resign',
        'alasan_resign',
        'resigned_by',
        'resigned_settlement_json',
        'reaktivasi_history_json',
        'status_pencairan_resign',
        'resign_snapshot_bank',
        'resign_snapshot_no_rekening',
        'resign_snapshot_atas_nama',
        'resign_akun_kas_pencairan',
        'tanggal_pencairan_resign',
        'dicairkan_resign_oleh',
        'catatan_pencairan_resign',
        'bukti_pencairan_resign_path',
        'bukti_pencairan_resign_nama_asli',
        'bukti_pencairan_resign_mime',
        'limit_custom',
        'limit_custom_keterangan',
        'no_hp',
        'alamat',
        'foto_url',
    ];

    protected $casts = [
        'gate_synced_at' => 'datetime',
        'tanggal_mulai_kerja' => 'date',
        'tanggal_jadi_anggota' => 'date',
        'tanggal_resign' => 'date',
        'tanggal_pencairan_resign' => 'date',
        'resigned_settlement_json' => 'array',
        'reaktivasi_history_json' => 'array',
        'limit_custom' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dicairkanResignOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicairkan_resign_oleh');
    }

    public function perusahaan(): BelongsTo
    {
        return $this->belongsTo(Perusahaan::class);
    }

    public function departemen(): BelongsTo
    {
        return $this->belongsTo(Departemen::class);
    }

    public function divisiMaster(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_id');
    }

    public function jabatanMaster(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function simpanan(): HasMany
    {
        return $this->hasMany(Simpanan::class);
    }

    public function pinjaman(): HasMany
    {
        return $this->hasMany(Pinjaman::class);
    }

    public function pengajuanLimit(): HasMany
    {
        return $this->hasMany(PengajuanLimit::class);
    }

    public function rekening(): HasMany
    {
        return $this->hasMany(RekeningAnggota::class);
    }

    public function rekeningTabungan(): HasMany
    {
        return $this->hasMany(RekeningTabungan::class);
    }

    public function rekeningTabunganAktif(): ?RekeningTabungan
    {
        return $this->rekeningTabungan()
            ->where('status', 'aktif')
            ->latest('id')
            ->first();
    }

    /**
     * Hitung lama keanggotaan dalam tahun (desimal), acuan untuk limit pinjaman.
     */
    public function getLamaKeanggotaanTahunAttribute(): float
    {
        return $this->tanggal_jadi_anggota->diffInDays(now()) / 365;
    }

    /**
     * Format durasi masa keanggotaan yang mudah dibaca (tahun, bulan, dan hari).
     */
    public static function formatLamaKeanggotaan(?CarbonInterface $tanggal): string
    {
        if (! $tanggal) {
            return '-';
        }

        $mulai = $tanggal->copy()->startOfDay();
        $sekarang = now()->startOfDay();

        if ($mulai->greaterThanOrEqualTo($sekarang)) {
            return 'Baru bergabung';
        }

        $diff = $mulai->diff($sekarang);
        $bagian = [];
        if ($diff->y > 0) {
            $bagian[] = "{$diff->y} tahun";
        }
        if ($diff->m > 0) {
            $bagian[] = "{$diff->m} bulan";
        }
        if ($diff->d > 0) {
            $bagian[] = "{$diff->d} hari";
        }

        return count($bagian) > 0 ? implode(' ', $bagian) : 'Baru bergabung';
    }

    /**
     * Pinjaman aktif pertama (untuk display/info di tempat yang butuh single row).
     * Untuk aggregate multi pinjaman, pakai pinjamanAktifDenganAgregat().
     */
    public function pinjamanAktif(): ?Pinjaman
    {
        return $this->pinjaman()->where('status', 'aktif')->first();
    }

    /**
     * Collection semua pinjaman berstatus aktif (bisa lebih dari 1, misal setelah reloan).
     */
    public function pinjamanAktifList(): Collection
    {
        return $this->pinjaman()->where('status', 'aktif')->get();
    }

    /**
     * Aggregate dari SEMUA pinjaman aktif:
     *   - sisa_total: total sisa angsuran (gabungan angsuran biasa belum_bayar
     *                + angsuran_percepatan belum_bayar dari pengajuan aktif per pinjaman)
     *   - cicilan_pokok_weighted_avg: weighted avg nominal_pokok angsuran aktif
     *                                 (Σ(pokok × sisa) / Σsisa)
     *   - pinjaman_aktif_list: Collection semua pinjaman aktif (untuk cek flag privilege)
     *
     * Return null jika tidak ada pinjaman aktif.
     * Anti N+1: 1 query besar dengan subquery aggregate di SELECT utama (sisa + cicilan_pokok per pinjaman).
     */
    public function pinjamanAktifDenganAgregat(): ?array
    {
        // Subquery untuk cicilan_pokok per pinjaman (weighted avg dari angsuran belum_bayar
        // + angsuran_percepatan belum_bayar). Filter angsuran biasa != 'digantikan'.
        $cicilanPokokSubquery = DB::table('angsuran')
            ->selectRaw('AVG(nominal_pokok)')
            ->whereColumn('angsuran.pinjaman_id', 'pinjaman.id')
            ->where('angsuran.status', 'belum_bayar');

        $cicilanPokokPercepatanSubquery = DB::table('angsuran_percepatan')
            ->selectRaw('AVG(angsuran_percepatan.nominal_pokok)')
            ->join('pengajuan_percepatan', 'pengajuan_percepatan.id', '=', 'angsuran_percepatan.pengajuan_percepatan_id')
            ->whereColumn('pengajuan_percepatan.pinjaman_id', 'pinjaman.id')
            ->where('pengajuan_percepatan.status', 'aktif')
            ->where('angsuran_percepatan.status', 'belum_bayar');

        $pinjamanAktifs = $this->pinjaman()
            ->select('pinjaman.*')
            ->selectSub($cicilanPokokSubquery, 'cicilan_pokok_avg')
            ->selectSub($cicilanPokokPercepatanSubquery, 'cicilan_pokok_percepatan_avg')
            ->withCount([
                'angsuran as sisa_angsuran' => fn ($q) => $q->where('angsuran.status', 'belum_bayar'),
                'angsuranPercepatan as sisa_angsuran_percepatan' => function ($q) {
                    $q->where('angsuran_percepatan.status', 'belum_bayar')
                        ->whereHas('pengajuan', fn ($q2) => $q2->where('pengajuan_percepatan.status', 'aktif'));
                },
            ])
            ->where('status', 'aktif')
            ->get();

        if ($pinjamanAktifs->isEmpty()) {
            return null;
        }

        $sisaTotal = 0;
        $pokokWeightedSum = 0;
        $sisaWeightedSum = 0;

        foreach ($pinjamanAktifs as $p) {
            $sisa = (int) (($p->sisa_angsuran ?? 0) + ($p->sisa_angsuran_percepatan ?? 0));
            $sisaTotal += $sisa;

            // Cicilan pokok: weighted avg dari kedua sumber (konversi decimal ke float).
            $pokokLama = (float) ($p->cicilan_pokok_avg ?? 0);
            $pokokBaru = (float) ($p->cicilan_pokok_percepatan_avg ?? 0);
            $sisaLama = (int) ($p->sisa_angsuran ?? 0);
            $sisaBaru = (int) ($p->sisa_angsuran_percepatan ?? 0);

            // Weighted avg per pinjaman: (Σ(pokok × sisa)) / Σsisa
            $pokokTimesSisa = ($pokokLama * $sisaLama) + ($pokokBaru * $sisaBaru);
            $sisaPerPinjaman = $sisaLama + $sisaBaru;

            if ($sisaPerPinjaman > 0) {
                $pokokWeightedSum += $pokokTimesSisa;
                $sisaWeightedSum += $sisaPerPinjaman;
            }
        }

        $cicilanPokokWeightedAvg = $sisaWeightedSum > 0
            ? $pokokWeightedSum / $sisaWeightedSum
            : 0.0;

        return [
            'pinjaman_aktif_list' => $pinjamanAktifs,
            'sisa_total' => $sisaTotal,
            'cicilan_pokok_weighted_avg' => (float) $cicilanPokokWeightedAvg,
        ];
    }

    /**
     * Hitung agregat pinjaman aktif di memori dari koleksi yang sudah eager-load
     * angsuran & pengajuanPercepatan.angsuranBaru (0 SQL tambahan).
     *
     * @param  Collection<int, Pinjaman>  $pinjamanAktifs
     */
    public static function agregatDariKoleksiPinjamanAktif(Collection $pinjamanAktifs): ?array
    {
        if ($pinjamanAktifs->isEmpty()) {
            return null;
        }

        $sisaTotal = 0;
        $pokokWeightedSum = 0.0;

        foreach ($pinjamanAktifs as $p) {
            $belumNormal = $p->angsuran->where('status', 'belum_bayar');
            $belumBaru = $p->pengajuanPercepatan
                ->where('status', 'aktif')
                ->flatMap->angsuranBaru
                ->where('status', 'belum_bayar');

            $sisaLama = $belumNormal->count();
            $sisaBaru = $belumBaru->count();
            $sisaTotal += $sisaLama + $sisaBaru;

            if (($sisaLama + $sisaBaru) > 0) {
                $pokokWeightedSum += (float) $belumNormal->sum('nominal_pokok')
                    + (float) $belumBaru->sum('nominal_pokok');
            }
        }

        return [
            'pinjaman_aktif_list' => $pinjamanAktifs,
            'sisa_total' => $sisaTotal,
            'cicilan_pokok_weighted_avg' => $sisaTotal > 0 ? (float) ($pokokWeightedSum / $sisaTotal) : 0.0,
        ];
    }

    /**
     * Ringkasan data yang dibutuhkan saat proses resign:
     *   - Total simpanan per jenis (pokok, wajib, dana_sosial)
     *   - Sisa pinjaman aktif (semua pinjaman berstatus 'aktif')
     *   - Total tagihan pelunasan (gabungan angsuran biasa + angsuran_percepatan aktif)
     *   - Estimasi pengembalian neto (simpanan_pokok+wajib - tagihan, min 0)
     *
     * Read-only: tidak mengubah data apapun. Dipakai oleh ResignService::ringkasan()
     * untuk preview di modal konfirmasi sebelum admin submit.
     */
    public function ringkasanResign(): array
    {
        // 1 query conditional aggregation (ganti 3x sum per jenis)
        $agg = $this->simpanan()
            ->selectRaw("SUM(CASE WHEN jenis = 'pokok' THEN jumlah ELSE 0 END) as pokok")
            ->selectRaw("SUM(CASE WHEN jenis = 'wajib' THEN jumlah ELSE 0 END) as wajib")
            ->selectRaw("SUM(CASE WHEN jenis = 'dana_sosial' THEN jumlah ELSE 0 END) as sosial")
            ->first();
        $simpananPokok = (float) ($agg->pokok ?? 0);
        $simpananWajib = (float) ($agg->wajib ?? 0);
        $danaSosial = (float) ($agg->sosial ?? 0);
        $totalSimpananKembali = $simpananPokok + $simpananWajib;

        $pinjamanAktif = $this->pinjaman()
            ->where('status', 'aktif')
            ->with(['angsuran', 'pengajuanPercepatan.angsuranBaru'])
            ->get();
        $totalSisaPinjaman = 0.0;
        $detail = [];
        foreach ($pinjamanAktif as $p) {
            // 1x jadwalAktif (memo) per pinjaman via agregat tunggal
            $jadwal = $p->agregatJadwalAktif();
            $totalSisaPinjaman += $jadwal['sisa_bayar'];
            $detail[] = [
                'id' => $p->id,
                'nominal_awal' => (float) $p->nominal,
                'sisa_tagihan' => (float) $jadwal['sisa_bayar'],
                'sisa_cicilan' => $jadwal['sisa'],
            ];
        }

        $kembalianNeto = max(0, $totalSimpananKembali - $totalSisaPinjaman);
        $alokasiDariPokok = min($simpananPokok, max(0, $totalSisaPinjaman));
        $sisaPokokSetelahPelunasan = $simpananPokok - $alokasiDariPokok;
        $sisaWajibSetelahPelunasan = max(0, $simpananWajib - max(0, $totalSisaPinjaman - $simpananPokok));
        $shortfall = max(0, $totalSisaPinjaman - $totalSimpananKembali);

        $rekeningTabungan = $this->rekeningTabunganAktif();
        $tabunganRingkasan = ['ada' => false, 'no_rekening' => null, 'saldo' => 0.0, 'bunga_berjalan' => 0.0, 'total_kembali' => 0.0];
        if ($rekeningTabungan) {
            $estimasi = app(PerhitunganBungaTabunganService::class)
                ->estimasiBulanBerjalan($rekeningTabungan);
            $bungaBerjalan = ($estimasi['sudah_diposting'] ?? false) ? 0.0 : (float) ($estimasi['bunga_bersih'] ?? 0);
            $saldoTab = (float) $rekeningTabungan->saldo;
            $tabunganRingkasan = [
                'ada' => true,
                'no_rekening' => $rekeningTabungan->no_rekening,
                'saldo' => $saldoTab,
                'bunga_berjalan' => $bungaBerjalan,
                'total_kembali' => round($saldoTab + $bungaBerjalan, 2),
            ];
        }

        $daftarRekening = $this->rekening()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'nama_bank' => $r->nama_bank,
                'no_rekening' => $r->no_rekening,
                'atas_nama' => $r->atas_nama,
                'is_default' => (bool) $r->is_default,
            ])
            ->values()
            ->all();

        $rekeningDefault = $daftarRekening[0] ?? null;

        return [
            'simpanan' => [
                'pokok' => $simpananPokok,
                'wajib' => $simpananWajib,
                'dana_sosial' => $danaSosial,
                'total_pokok_wajib' => $totalSimpananKembali,
            ],
            'tabungan' => $tabunganRingkasan,
            'rekening_tujuan' => $rekeningDefault,
            'daftar_rekening' => $daftarRekening,
            'pinjaman' => [
                'jumlah_pinjaman_aktif' => $pinjamanAktif->count(),
                'sisa_tagihan' => $totalSisaPinjaman,
                'detail' => $detail,
            ],
            'estimasi_pengembalian' => [
                'tagihan_pelunasan' => $totalSisaPinjaman,
                'simpanan_total' => $totalSimpananKembali,
                'alokasi_dari_pokok' => $alokasiDariPokok,
                'kembali_pokok' => $sisaPokokSetelahPelunasan,
                'kembali_wajib' => $sisaWajibSetelahPelunasan,
                'kembali_tabungan' => $tabunganRingkasan['total_kembali'],
                'total_dikembalikan' => round($kembalianNeto + $tabunganRingkasan['total_kembali'], 2),
                'dana_sosial_hangus' => $danaSosial,
                'cukup_untuk_pelunasan' => $totalSimpananKembali >= $totalSisaPinjaman,
                'shortfall' => $shortfall,
            ],
        ];
    }

    public function dataSlipResign(): array
    {
        $this->loadMissing([
            'jabatanMaster',
            'departemen',
            'divisiMaster',
            'dicairkanResignOleh:id,name',
        ]);

        $settlement = $this->resigned_settlement_json ?? [];
        $bankTujuan = $this->resign_snapshot_bank ?? ($settlement['rekening_tujuan']['nama_bank'] ?? null);
        $noRekTujuan = $this->resign_snapshot_no_rekening ?? ($settlement['rekening_tujuan']['no_rekening'] ?? null);
        $atasNamaTujuan = $this->resign_snapshot_atas_nama ?? ($settlement['rekening_tujuan']['atas_nama'] ?? null);

        $jabatanMaster = $this->getRelationValue('jabatanMaster');
        $departemenRel = $this->getRelationValue('departemen');
        $divisiRel = $this->getRelationValue('divisiMaster');
        $jabatanRaw = (string) ($this->jabatan ?? '');
        $jabatanTampil = $jabatanMaster?->nama ?? match (strtolower($jabatanRaw)) {
            'hod' => 'Head of Department (HOD)',
            'staff' => 'Staff',
            '' => '-',
            default => ucwords($jabatanRaw),
        };

        $bendaharaFallback = Role::where('name', 'bendahara')->where('guard_name', 'web')->exists()
            ? User::role('bendahara')->value('name')
            : null;
        $dicairkanOlehNama = $this->dicairkanResignOleh?->name ?? ($settlement['dicairkan_oleh'] ?? null);

        return [
            'anggota' => [
                'id' => $this->id,
                'no_karyawan' => $this->no_karyawan,
                'nama' => $this->nama,
                'cabang' => $this->cabang,
                'unit_bisnis' => $this->unit_bisnis,
                'departemen' => $departemenRel?->nama ?? $this->department,
                'divisi' => $divisiRel?->nama ?? $this->divisi,
                'jabatan' => $jabatanTampil,
                'status' => $this->status,
                'tanggal_jadi_anggota' => $this->tanggal_jadi_anggota?->copy()->locale('id')->translatedFormat('d F Y'),
                'tanggal_resign' => $this->tanggal_resign?->copy()->locale('id')->translatedFormat('d F Y'),
                'alasan_resign' => $this->alasan_resign,
            ],
            'settlement' => [
                'mode' => $settlement['mode'] ?? ($this->status === 'resign_menunggu' ? 'menunggu_pelunasan_akhir' : 'selesai'),
                'simpanan_pokok_total' => (float) ($settlement['simpanan_pokok_total'] ?? 0),
                'simpanan_wajib_total' => (float) ($settlement['simpanan_wajib_total'] ?? 0),
                'dana_sosial_hangus' => (float) ($settlement['dana_sosial_hangus'] ?? 0),
                'tagihan_pelunasan' => (float) ($settlement['tagihan_pelunasan'] ?? 0),
                'terpakai_pelunasan' => (float) ($settlement['terpakai_pelunasan'] ?? (($settlement['alokasi_dari_pokok'] ?? 0) + ($settlement['alokasi_dari_wajib'] ?? 0))),
                'alokasi_dari_pokok' => (float) ($settlement['alokasi_dari_pokok'] ?? 0),
                'alokasi_dari_wajib' => (float) ($settlement['alokasi_dari_wajib'] ?? 0),
                'shortfall' => (float) ($settlement['shortfall'] ?? 0),
                'cicilan_akhir_jatuh_tempo' => $settlement['cicilan_akhir_jatuh_tempo'] ?? null,
                'kembali_pokok' => (float) ($settlement['kembali_pokok'] ?? 0),
                'kembali_wajib' => (float) ($settlement['kembali_wajib'] ?? 0),
                'tabungan_no_rekening' => $settlement['tabungan_no_rekening'] ?? null,
                'tabungan_bunga_prorata' => (float) ($settlement['tabungan_bunga_prorata'] ?? 0),
                'kembali_tabungan' => (float) ($settlement['kembali_tabungan'] ?? 0),
                'total_dikembalikan' => (float) ($settlement['total_dikembalikan'] ?? 0),
                'terbilang_total' => TerbilangHelper::angkaKeTerbilang((float) ($settlement['total_dikembalikan'] ?? 0)),
                'tanggal_proses' => $settlement['tanggal_proses'] ?? $this->tanggal_resign?->format('Y-m-d'),
                'aktor' => $settlement['aktor'] ?? null,
                'pinjaman_rincian' => $settlement['pinjaman_rincian'] ?? [],
                'rekening_tujuan' => ($bankTujuan || $noRekTujuan) ? [
                    'nama_bank' => $bankTujuan,
                    'no_rekening' => $noRekTujuan,
                    'atas_nama' => $atasNamaTujuan,
                ] : null,
                'status_pencairan' => $this->status_pencairan_resign ?? ($settlement['status_pencairan'] ?? null),
                'tanggal_pencairan' => $this->tanggal_pencairan_resign?->format('Y-m-d') ?? ($settlement['tanggal_pencairan'] ?? null),
                'dicairkan_oleh' => $dicairkanOlehNama,
                'nama_bendahara' => $dicairkanOlehNama ?: ($bendaharaFallback ?: 'Bendahara Koperasi'),
            ],
            'doc_no' => $settlement['doc_no'] ?? null,
            'kota_ttd' => config('koperasi.kota_ttd', 'Banjarmasin'),
        ];
    }

    public static function generateNoAnggota(): string
    {
        $tahun = now()->year;
        $prefix = "ANG-{$tahun}-";

        return DB::transaction(function () use ($tahun, $prefix) {
            $counter = PenomoranDokumen::where('jenis', 'ANG')
                ->where('tahun', $tahun)
                ->lockForUpdate()
                ->first();

            if (! $counter) {
                PenomoranDokumen::insertOrIgnore([
                    'jenis' => 'ANG',
                    'tahun' => $tahun,
                    'terakhir' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $counter = PenomoranDokumen::where('jenis', 'ANG')
                    ->where('tahun', $tahun)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $nomorTerakhir = self::where('no_anggota', 'like', "{$prefix}%")
                ->orderByDesc('no_anggota')
                ->value('no_anggota');

            $urutanTabel = $nomorTerakhir
                ? (int) substr($nomorTerakhir, strlen($prefix))
                : 0;

            $berikutnya = max((int) $counter->terakhir, $urutanTabel) + 1;
            $counter->update(['terakhir' => $berikutnya]);

            return sprintf('ANG-%d-%04d', $tahun, $berikutnya);
        }, 3);
    }
}
