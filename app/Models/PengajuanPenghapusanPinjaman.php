<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengajuanPenghapusanPinjaman extends Model
{
    use HasFactory;

    protected $table = 'pengajuan_penghapusan_pinjaman';

    protected $fillable = [
        'pinjaman_id',
        'anggota_id',
        'nomor_dokumen',
        'pengaju_user_id',
        'tanggal_pengajuan',
        'alasan',
        'nominal_pinjaman',
        'total_pokok_terbayar',
        'total_bunga_terbayar',
        'sisa_cicilan',
        'sisa_pokok',
        'sisa_bunga',
        'sisa_total_tagihan',
        'status',
        'approved_bendahara_by',
        'approved_bendahara_at',
        'catatan_bendahara',
        'approved_ketua_by',
        'approved_ketua_at',
        'catatan_ketua',
        'approved_pengawas_3_by',
        'approved_pengawas_3_at',
        'catatan_pengawas_3',
        'approved_pengawas_2_by',
        'approved_pengawas_2_at',
        'catatan_pengawas_2',
        'approved_pengawas_1_by',
        'approved_pengawas_1_at',
        'catatan_pengawas_1',
        'ditolak_oleh_user_id',
        'ditolak_pada',
        'tahap_ditolak',
        'catatan_tolak',
        'disetujui_pada',
    ];

    protected $casts = [
        'tanggal_pengajuan' => 'date',
        'nominal_pinjaman' => 'decimal:2',
        'total_pokok_terbayar' => 'decimal:2',
        'total_bunga_terbayar' => 'decimal:2',
        'sisa_cicilan' => 'integer',
        'sisa_pokok' => 'decimal:2',
        'sisa_bunga' => 'decimal:2',
        'sisa_total_tagihan' => 'decimal:2',
        'approved_bendahara_at' => 'datetime',
        'approved_ketua_at' => 'datetime',
        'approved_pengawas_3_at' => 'datetime',
        'approved_pengawas_2_at' => 'datetime',
        'approved_pengawas_1_at' => 'datetime',
        'ditolak_pada' => 'datetime',
        'disetujui_pada' => 'datetime',
    ];

    public const STATUS_BERJALAN = [
        'diajukan',
        'approved_pengawas_3',
        'approved_pengawas_2',
    ];

    public const STATUS_LABEL = [
        'diajukan' => 'Menunggu Persetujuan 3 Pengawas',
        'approved_pengawas_3' => 'Menunggu Persetujuan Pengawas',
        'approved_pengawas_2' => 'Menunggu Persetujuan Pengawas',
        'disetujui' => 'Disetujui (Dihapusbukukan)',
        'ditolak' => 'Ditolak',
    ];

    public const TAHAP_DITOLAK_LABEL = [
        'pengawas_3' => 'Pengawas 3',
        'pengawas_2' => 'Pengawas 2',
        'pengawas_1' => 'Pengawas 1 (Ketua Pengawas)',
        'bendahara' => 'Bendahara',
        'ketua' => 'Ketua Koperasi',
        'pengurus' => 'Pengurus',
    ];

    public function pinjaman(): BelongsTo
    {
        return $this->belongsTo(Pinjaman::class);
    }

    public function anggota(): BelongsTo
    {
        return $this->belongsTo(Anggota::class);
    }

    public function pengaju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengaju_user_id');
    }

    public function approverBendahara(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_bendahara_by');
    }

    public function approverKetua(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_ketua_by');
    }

    public function approverPengawas3(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_pengawas_3_by');
    }

    public function approverPengawas2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_pengawas_2_by');
    }

    public function approverPengawas1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_pengawas_1_by');
    }

    public function penolak(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditolak_oleh_user_id');
    }

    public function isBerjalan(): bool
    {
        return in_array($this->status, self::STATUS_BERJALAN, true);
    }

    public function sudahDisetujuiLevel(int $level): bool
    {
        return match ($level) {
            3 => $this->approved_pengawas_3_at !== null,
            2 => $this->approved_pengawas_2_at !== null,
            1 => $this->approved_pengawas_1_at !== null,
            default => false,
        };
    }

    public function jumlahPengawasSetuju(): int
    {
        $total = 0;

        foreach ([3, 2, 1] as $level) {
            if ($this->sudahDisetujuiLevel($level)) {
                $total++;
            }
        }

        return $total;
    }

    public function semuaPengawasSetuju(): bool
    {
        return $this->jumlahPengawasSetuju() === 3;
    }

    public function statusLabelDinamis(): string
    {
        if ($this->status === 'disetujui') {
            return self::STATUS_LABEL['disetujui'];
        }

        if ($this->status === 'ditolak') {
            return self::STATUS_LABEL['ditolak'];
        }

        $jumlah = $this->jumlahPengawasSetuju();

        return "Menunggu Persetujuan Pengawas ({$jumlah}/3 Setuju)";
    }

    public function getTimelineApproval(): array
    {
        $ditolak = $this->status === 'ditolak';

        $slotPengawas = function (int $level, string $label, $approver, $approvedAt, ?string $catatanSlot) use ($ditolak): array {
            $kodeTahap = "pengawas_{$level}";
            $ditolakDiTahapIni = $ditolak && $this->tahap_ditolak === $kodeTahap;

            if ($ditolakDiTahapIni) {
                return [
                    'tahap' => $kodeTahap,
                    'label' => $label,
                    'user' => $this->penolak?->name ?? '-',
                    'tanggal' => $this->ditolak_pada?->translatedFormat('d M Y, H:i') ?? '-',
                    'catatan' => $this->catatan_tolak,
                    'status' => 'rejected',
                ];
            }

            if ($approvedAt !== null) {
                return [
                    'tahap' => $kodeTahap,
                    'label' => $label,
                    'user' => $approver?->name ?? 'Dilewati Otomatis',
                    'tanggal' => $approvedAt->translatedFormat('d M Y, H:i'),
                    'catatan' => $catatanSlot,
                    'status' => 'done',
                ];
            }

            return [
                'tahap' => $kodeTahap,
                'label' => $label,
                'user' => $ditolak ? 'Dihentikan (Ditolak Pengawas Lain)' : 'Menunggu',
                'tanggal' => '-',
                'catatan' => null,
                'status' => $ditolak ? 'pending' : 'current',
            ];
        };

        return [
            [
                'tahap' => 'pengajuan',
                'label' => 'Pengajuan (Ketua Koperasi / Super Admin)',
                'user' => $this->pengaju?->name ?? '-',
                'tanggal' => $this->tanggal_pengajuan?->translatedFormat('d M Y') ?? '-',
                'catatan' => $this->alasan,
                'status' => 'done',
            ],
            $slotPengawas(1, 'Persetujuan Pengawas 1 (Ketua Pengawas)', $this->approverPengawas1, $this->approved_pengawas_1_at, $this->catatan_pengawas_1),
            $slotPengawas(2, 'Persetujuan Pengawas 2', $this->approverPengawas2, $this->approved_pengawas_2_at, $this->catatan_pengawas_2),
            $slotPengawas(3, 'Persetujuan Pengawas 3', $this->approverPengawas3, $this->approved_pengawas_3_at, $this->catatan_pengawas_3),
        ];
    }
}
