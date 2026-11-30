<?php

namespace App\Models;

use App\Helpers\TerbilangHelper;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Role;

class Pinjaman extends Model
{
    use HasFactory;

    /** Status sebelum keputusan Ketua: masih boleh diedit/dibatalkan mandiri oleh pemohon. */
    public const STATUS_PRA_KETUA = [
        'diajukan',
        'approved_admin',
        'approved_bendahara',
    ];

    protected $table = 'pinjaman';

    protected $fillable = [
        'anggota_id',
        'pengaju_user_id',
        'nomor_dokumen',
        'nominal',
        'tenor_bulan',
        'nominal_diminta',
        'tenor_diminta',
        'nominal_disetujui_bendahara',
        'tenor_disetujui_bendahara',
        'nominal_disetujui',
        'tenor_disetujui',
        'kas_saldo_bendahara',
        'kas_saldo_ketua',
        'kas_sisa_ketua',
        'keperluan',
        'snapshot_bank',
        'snapshot_no_rekening',
        'snapshot_atas_nama',
        'persentase_bunga',
        'status',
        'cair_oleh_bendahara',
        'sudah_pakai_privilege_reloan',
        'tanggal_pengajuan',
        'diedit_pada',
        'jumlah_edit',
        'tanggal_pencairan',
        'disetujui_pada',
        'disetujui_ketua_pada',
        'dibatalkan_pada',
        'dibatalkan_oleh',
        'alasan_batal',
        'dicairkan_oleh',
        'versi_syarat',
        'ip_address_setuju',
        'user_agent_setuju',
        'catatan_admin',
        'catatan_bendahara',
        'catatan_ketua',
        'catatan_pencairan',
        'bukti_pencairan_path',
        'bukti_pencairan_nama_asli',
        'bukti_pencairan_mime',
        'sudah_pakai_percepatan',
        'verification_revoked_at',
    ];

    protected $casts = [
        'nominal' => 'decimal:2',
        'persentase_bunga' => 'decimal:2',
        'cair_oleh_bendahara' => 'boolean',
        'sudah_pakai_privilege_reloan' => 'boolean',
        'tanggal_pengajuan' => 'date',
        'diedit_pada' => 'datetime',
        'jumlah_edit' => 'integer',
        'tanggal_pencairan' => 'date',
        'disetujui_pada' => 'datetime',
        'disetujui_ketua_pada' => 'datetime',
        'dibatalkan_pada' => 'datetime',
        'sudah_pakai_percepatan' => 'boolean',
        'verification_revoked_at' => 'datetime',
    ];

    public function getTanggalCairAttribute()
    {
        return $this->tanggal_pencairan;
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengaju_user_id');
    }

    public function dicairkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicairkan_oleh');
    }

    public function dibatalkanOleh(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibatalkan_oleh');
    }

    public function bisaDieditOlehPemohon(): bool
    {
        return in_array($this->status, self::STATUS_PRA_KETUA, true);
    }

    public function bisaDibatalkanOlehPemohon(): bool
    {
        return in_array($this->status, self::STATUS_PRA_KETUA, true);
    }

    public function angsuran(): HasMany
    {
        return $this->hasMany(Angsuran::class);
    }

    public function angsuranBelumBayar(): HasMany
    {
        return $this->angsuran()->where('status', 'belum_bayar');
    }

    public function sisaAngsuran(): int
    {
        $attrs = $this->getAttributes();
        if (array_key_exists('angsuran_belum_bayar_count', $attrs)) {
            return (int) $attrs['angsuran_belum_bayar_count'];
        }
        if ($this->relationLoaded('angsuranBelumBayar')) {
            return $this->getRelation('angsuranBelumBayar')->count();
        }
        if ($this->relationLoaded('angsuran')) {
            return $this->getRelation('angsuran')->where('status', 'belum_bayar')->count();
        }

        return $this->angsuranBelumBayar()->count();
    }

    public function cicilanPokok(): float
    {
        return (float) ($this->angsuran()
            ->where('status', 'belum_bayar')
            ->avg('nominal_pokok') ?? 0);
    }

    public function angsuranPercepatan()
    {
        return $this->hasManyThrough(
            AngsuranPercepatan::class,
            PengajuanPercepatan::class,
            'pinjaman_id',
            'pengajuan_percepatan_id'
        );
    }

    public function pengajuanPercepatan()
    {
        return $this->hasMany(PengajuanPercepatan::class);
    }

    public function pengajuanPenghapusan(): HasMany
    {
        return $this->hasMany(PengajuanPenghapusanPinjaman::class);
    }

    /**
     * Memo jadwal aktif per instance. Empat helper agregat (sisa/total/bayar/pokok)
     * membaca jadwal yang sama — tanpa memo, tiap helper = 2-3 query (N+1 fan-out).
     * Pakai refresh() + jadwalAktifCache = null bila butuh data fresh setelah update.
     *
     * @var Collection|null
     */
    protected $jadwalAktifCache = null;

    public function refresh()
    {
        $this->jadwalAktifCache = null;

        return parent::refresh();
    }

    public function jadwalAktif()
    {
        if ($this->jadwalAktifCache !== null) {
            return $this->jadwalAktifCache;
        }

        if ($this->relationLoaded('pengajuanPercepatan')) {
            $pengajuanAktif = $this->getRelation('pengajuanPercepatan')
                ->where('status', 'aktif')
                ->sortByDesc(fn ($pp) => [$pp->created_at?->timestamp ?? 0, $pp->id])
                ->first();
        } else {
            $pengajuanAktif = $this->pengajuanPercepatan()->where('status', 'aktif')->latest()->first();
        }

        if ($this->relationLoaded('angsuran')) {
            $lama = $this->getRelation('angsuran')
                ->where('status', '!=', 'digantikan')
                ->sortBy('cicilan_ke')
                ->values();
        } else {
            $lama = $this->angsuran()->where('status', '!=', 'digantikan')->orderBy('cicilan_ke')->get();
        }

        if (! $pengajuanAktif) {
            return $this->jadwalAktifCache = $lama;
        }

        $baru = $pengajuanAktif->relationLoaded('angsuranBaru')
            ? $pengajuanAktif->getRelation('angsuranBaru')->sortBy('cicilan_ke')->values()
            : $pengajuanAktif->angsuranBaru()->orderBy('cicilan_ke')->get();

        return $this->jadwalAktifCache = $lama->concat($baru);
    }

    /**
     * Agregat jadwal aktif dalam 1x load (ganti 4 helper terpisah = 4x jadwalAktif).
     * Return: ['total' => int, 'sisa' => int, 'sisa_bayar' => float, 'cicilan_pokok' => float]
     */
    public function agregatJadwalAktif(): array
    {
        $jadwal = $this->jadwalAktif();
        $belum = $jadwal->where('status', 'belum_bayar');

        return [
            'total' => $jadwal->count(),
            'sisa' => $belum->count(),
            'sisa_bayar' => (float) $belum->sum('total_bayar'),
            'cicilan_pokok' => (float) ($belum->avg('nominal_pokok') ?? 0),
        ];
    }

    public function totalCicilanAktif(): int
    {
        return $this->agregatJadwalAktif()['total'];
    }

    public function sisaCicilanAktif(): int
    {
        return $this->agregatJadwalAktif()['sisa'];
    }

    public function sisaTotalBayarAktif(): float
    {
        return $this->agregatJadwalAktif()['sisa_bayar'];
    }

    public function cicilanPokokAktif(): float
    {
        return $this->agregatJadwalAktif()['cicilan_pokok'];
    }

    public function verificationUrl(): string
    {
        return URL::temporarySignedRoute('verifikasi.bukti', $this->verificationExpiry(), ['pinjaman' => $this->id]);
    }

    /**
     * M-6: Masa berlaku URL verifikasi mengikuti umur pinjaman (bukan angka arbitrer).
     * Anchor = tanggal_pencairan (fallback tanggal_pengajuan) + tenor_bulan + tenggang 3 bulan
     * agar bukti cetak tetap dapat diverifikasi selama pinjaman berjalan plus masa arsip singkat.
     */
    private function verificationExpiry(): Carbon
    {
        $anchor = $this->tanggal_pencairan ?? $this->tanggal_pengajuan ?? now();

        return $anchor->copy()
            ->addMonthsNoOverflow((int) ($this->tenor_bulan ?? 0))
            ->addMonthsNoOverflow(3)
            ->endOfDay();
    }

    public function isVerificationRevoked(): bool
    {
        return $this->verification_revoked_at !== null;
    }

    public function getVerificationTimeline(): array
    {
        $ditolak = $this->status === 'ditolak';
        $dibatalkan = $this->status === 'dibatalkan';
        // Catatan 'Diajukan mandiri oleh ...' adalah penanda awal, bukan keputusan.
        $adaKeputusanAdmin = ! empty($this->catatan_admin)
            && $this->catatan_admin !== 'Diajukan mandiri oleh Sekretaris';
        $adaKeputusanBendahara = ! empty($this->catatan_bendahara)
            && $this->catatan_bendahara !== 'Diajukan mandiri oleh Bendahara';
        $ditolakAdmin = $ditolak && $adaKeputusanAdmin && ! $adaKeputusanBendahara && empty($this->catatan_ketua);
        $ditolakBendahara = $ditolak && $adaKeputusanBendahara && empty($this->catatan_ketua);
        $ditolakKetua = $ditolak && ! empty($this->catatan_ketua);
        $adminDone = in_array($this->status, ['approved_admin', 'approved_bendahara', 'approved_ketua', 'aktif', 'lunas', 'dihapusbukukan'], true)
            || $ditolakBendahara
            || $ditolakKetua
            || ($dibatalkan && ($adaKeputusanAdmin || $this->catatan_admin === 'Diajukan mandiri oleh Sekretaris'));
        $bendaharaDone = in_array($this->status, ['approved_bendahara', 'approved_ketua', 'aktif', 'lunas', 'dihapusbukukan'], true)
            || $ditolakKetua
            || ($dibatalkan && ($adaKeputusanBendahara || $this->nominal_disetujui_bendahara !== null));
        $ketuaDone = in_array($this->status, ['approved_ketua', 'aktif', 'lunas', 'dihapusbukukan'], true)
            || ($dibatalkan && $this->disetujui_ketua_pada !== null);
        $cairDone = in_array($this->status, ['aktif', 'lunas', 'dihapusbukukan'], true);

        $adminData = $this->parseApprovalNote($this->catatan_admin);
        $bendaharaData = $this->parseApprovalNote($this->catatan_bendahara);
        $ketuaData = $this->parseApprovalNote($this->catatan_ketua);
        if ($cairDone && ! $this->relationLoaded('dicairkanOleh')) {
            $this->loadMissing('dicairkanOleh');
        }
        if ($dibatalkan && ! $this->relationLoaded('dibatalkanOleh')) {
            $this->loadMissing('dibatalkanOleh');
        }
        if (! $this->relationLoaded('pengaju')) {
            $this->loadMissing('pengaju');
        }

        $timeline = [
            [
                'label' => 'Pengajuan Anggota',
                'date' => $this->tanggal_pengajuan?->translatedFormat('d F Y') ?? '-',
                'user' => $this->pengaju?->name ?? 'Belum tercatat',
                'status' => 'done',
                'icon' => 'file-text',
            ],
            [
                'label' => 'Verifikasi Sekretaris',
                'date' => $adminData['date'] ?? '-',
                'user' => $adminData['user'] ?? 'Belum tercatat',
                'status' => $ditolakAdmin ? 'rejected' : ($adminDone ? 'done' : ($dibatalkan ? 'pending' : 'current')),
                'icon' => 'shield-check',
            ],
            [
                'label' => 'Verifikasi Bendahara',
                'date' => $bendaharaData['date'] ?? '-',
                'user' => $bendaharaData['user'] ?? 'Belum tercatat',
                'status' => $ditolakBendahara ? 'rejected' : ($bendaharaDone ? 'done' : ($adminDone && ! $dibatalkan && ! $ditolak ? 'current' : 'pending')),
                'icon' => 'shield-check',
            ],
            [
                'label' => 'Persetujuan Ketua',
                'date' => $ketuaData['date'] ?? ($this->disetujui_ketua_pada?->translatedFormat('d F Y, H:i') ?? $this->disetujui_pada?->translatedFormat('d F Y, H:i') ?? '-'),
                'user' => $ketuaData['user'] ?? ($ketuaDone ? 'Ketua Koperasi' : 'Belum tercatat'),
                'status' => $ditolakKetua ? 'rejected' : ($ketuaDone ? 'done' : ($bendaharaDone && ! $dibatalkan && ! $ditolak ? 'current' : 'pending')),
                'icon' => 'user-check',
            ],
            [
                'label' => 'Pencairan & Transfer Bendahara',
                'date' => $cairDone ? ($this->tanggal_pencairan?->translatedFormat('d F Y') ?? '-') : '-',
                'user' => $cairDone ? ($this->dicairkanOleh?->name ?? 'Bendahara') : 'Menunggu pencairan akhir bulan',
                'status' => ($ditolak || $dibatalkan) ? 'pending' : ($cairDone ? 'done' : ($this->status === 'approved_ketua' ? 'current' : 'pending')),
                'icon' => 'banknote',
            ],
        ];

        if ($dibatalkan) {
            $pemilikUserId = $this->pengaju_user_id ?? $this->anggota?->user_id;
            $batalOlehPengurus = $this->dibatalkan_oleh && $pemilikUserId && (int) $this->dibatalkan_oleh !== (int) $pemilikUserId;
            $timeline[] = [
                'label' => $batalOlehPengurus ? 'Pencairan Dibatalkan Bendahara' : 'Dibatalkan oleh Pemohon',
                'date' => $this->dibatalkan_pada?->translatedFormat('d F Y, H:i') ?? '-',
                'user' => $this->dibatalkanOleh?->name ?? ($this->pengaju?->name ?? 'Pemohon'),
                'status' => 'rejected',
                'icon' => 'x-circle',
            ];
        }

        return $timeline;
    }

    private function parseApprovalNote(?string $note): array
    {
        if (! $note) {
            return [];
        }

        $result = ['date' => null, 'user' => null];

        if (preg_match('/pada\s+(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2})/i', $note, $matches)) {
            $result['date'] = Carbon::parse($matches[1])->translatedFormat('d F Y, H:i');
        } elseif (preg_match('/(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2})/', $note, $matches)) {
            $result['date'] = Carbon::parse($matches[1])->translatedFormat('d F Y, H:i');
        }

        if (preg_match('/oleh\s+([A-Za-z\s.]+?)(?:\s+pada|\s*$)/i', $note, $matches)) {
            $result['user'] = trim($matches[1]);
        } elseif (preg_match('/disetujui\s+oleh\s+([A-Za-z\s.]+)/i', $note, $matches)) {
            $result['user'] = trim($matches[1]);
        }

        return $result;
    }

    public function dataBukti(): array
    {
        $this->loadMissing([
            'anggota.jabatanMaster',
            'anggota.departemen',
            'anggota.divisiMaster',
            'angsuran',
            'pengaju',
            'pengajuanPercepatan.angsuranBaru',
            'dicairkanOleh:id,name',
        ]);

        // Gunakan jadwal aktif agar angsuran berstatus 'digantikan' pasca perubahan tenor tidak tercetak ganda.
        $angsuranList = $this->jadwalAktif()
            ->map(fn ($a) => [
                'cicilan_ke' => $a->cicilan_ke,
                'tanggal_jatuh_tempo' => $a->tanggal_jatuh_tempo?->copy()->locale('id')->translatedFormat('d M Y'),
                'nominal_pokok' => (float) $a->nominal_pokok,
                'nominal_bunga' => (float) $a->nominal_bunga,
                'total_bayar' => (float) $a->total_bayar,
                'status' => $a->status,
            ])
            ->values();

        $ketuaNama = Role::where('name', 'ketua_koperasi')->where('guard_name', 'web')->exists()
            ? User::role('ketua_koperasi')->value('name')
            : null;

        $jabatanMaster = $this->anggota->getRelationValue('jabatanMaster');
        $departemenRel = $this->anggota->getRelationValue('departemen');
        $divisiRel = $this->anggota->getRelationValue('divisiMaster');
        $jabatanRaw = (string) ($this->anggota->jabatan ?? '');
        $jabatanTampil = $jabatanMaster?->nama ?? match (strtolower($jabatanRaw)) {
            'hod' => 'Head of Department (HOD)',
            'staff' => 'Staff',
            '' => '-',
            default => ucwords($jabatanRaw),
        };

        return [
            'pinjaman' => [
                'id' => $this->id,
                'nomor_dokumen' => $this->nomor_dokumen,
                'status' => $this->status,
                'nominal' => (float) $this->nominal,
                'terbilang' => TerbilangHelper::angkaKeTerbilang($this->nominal),
                'tenor_bulan' => $this->tenor_bulan,
                'persentase_bunga' => (float) $this->persentase_bunga,
                'keperluan' => $this->keperluan,
                'tanggal_pengajuan' => $this->tanggal_pengajuan?->copy()->locale('id')->translatedFormat('d F Y'),
                'tanggal_cair' => $this->tanggal_pencairan?->copy()->locale('id')->translatedFormat('d F Y'),
                'disetujui_oleh_ketua_nama' => $ketuaNama ?: 'Ketua Koperasi',
                'dicairkan_oleh_nama' => $this->dicairkanOleh?->name,
                'rekening' => [
                    'bank' => $this->snapshot_bank,
                    'no_rekening' => $this->snapshot_no_rekening,
                    'atas_nama' => $this->snapshot_atas_nama,
                ],
                'anggota' => [
                    'id' => $this->anggota->id,
                    'no_anggota' => $this->anggota->no_anggota,
                    'no_karyawan' => $this->anggota->no_karyawan,
                    'nama' => $this->anggota->nama,
                    'cabang' => $this->anggota->cabang,
                    'unit_bisnis' => $this->anggota->unit_bisnis,
                    'departemen' => $departemenRel?->nama ?? $this->anggota->department,
                    'divisi' => $divisiRel?->nama ?? $this->anggota->divisi,
                    'jabatan' => $jabatanTampil,
                ],
                'verification_url' => $this->verificationUrl(),
            ],
            'kota_ttd' => config('koperasi.kota_ttd', 'Banjarmasin'),
            'angsuran' => $angsuranList,
            'totals' => [
                'pokok' => $angsuranList->sum('nominal_pokok'),
                'bunga' => $angsuranList->sum('nominal_bunga'),
                'angsuran' => $angsuranList->sum('total_bayar'),
            ],
        ];
    }
}
