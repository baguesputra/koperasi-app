<?php

namespace App\Http\Controllers\API\Pengurus;

use App\Http\Controllers\Controller;
use App\Http\Resources\PinjamanResource;
use App\Models\KasKoperasi;
use App\Models\Pinjaman;
use App\Services\Pinjaman\EligibilitasPinjamanService;
use App\Services\Pinjaman\PerhitunganBungaService;
use App\Services\Pinjaman\PersetujuanPinjamanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class PinjamanController extends Controller
{
    public function __construct(
        private PersetujuanPinjamanService $persetujuan,
        private PerhitunganBungaService $bunga,
        private EligibilitasPinjamanService $eligibilitas,
    ) {}

    private const TAHAP_STATUS = [
        'admin' => 'diajukan',
        'bendahara' => 'approved_admin',
        'ketua' => 'approved_bendahara',
        'pencairan' => 'approved_ketua',
    ];

    private const TAHAP_IZIN = [
        'admin' => 'pinjaman.tinjau-admin',
        'bendahara' => 'pinjaman.tinjau-bendahara',
        'ketua' => 'pinjaman.approve-ketua',
        'pencairan' => 'pinjaman.cairkan',
    ];

    private function tahapOrFail(Request $request): string
    {
        $tahap = (string) $request->input('tahap', 'admin');

        if (! array_key_exists($tahap, self::TAHAP_STATUS)) {
            abort(response()->json([
                'message' => 'Tahap tidak dikenal. Gunakan: admin, bendahara, ketua, pencairan.',
            ], 422));
        }

        if (! $request->user()->can(self::TAHAP_IZIN[$tahap])) {
            abort(response()->json([
                'message' => 'Anda tidak memiliki akses ke antrean tahap ini.',
            ], 403));
        }

        return $tahap;
    }

    /**
     * Antrean pinjaman per tahap verifikasi (mirror mock router antreanPinjaman).
     *
     * @response 200 {"tahap": "admin", "data": [{"id": 1}], "total": 1}
     */
    public function index(Request $request): JsonResponse
    {
        $tahap = $this->tahapOrFail($request);
        $tab = (string) $request->input('tab', 'menunggu');
        if (! in_array($tab, ['menunggu', 'riwayat'], true)) {
            return response()->json(['message' => 'Tab tidak dikenal. Gunakan: menunggu, riwayat.'], 422);
        }

        if ($tab === 'riwayat') {
            $query = Pinjaman::with(['anggota', 'pengaju.roles', 'dicairkanOleh:id,name', 'dibatalkanOleh:id,name', 'angsuran', 'pengajuanPercepatan.angsuranBaru'])
                ->latest('updated_at')
                ->latest('id');

            if ($tahap === 'admin') {
                $query->whereNotNull('catatan_admin')
                    ->whereIn('status', ['approved_admin', 'approved_bendahara', 'approved_ketua', 'aktif', 'lunas', 'ditolak']);
            } elseif ($tahap === 'bendahara' || $tahap === 'pencairan') {
                $query->whereNotNull('catatan_bendahara')
                    ->whereIn('status', ['approved_bendahara', 'approved_ketua', 'aktif', 'lunas', 'ditolak']);
            } else {
                $query->whereNotNull('catatan_ketua')
                    ->whereIn('status', ['approved_ketua', 'aktif', 'lunas', 'ditolak']);
            }

            $rows = $query->take(20)->get();

            return response()->json([
                'tahap' => $tahap,
                'tab' => $tab,
                'data' => PinjamanResource::collection($rows)->resolve(),
                'total' => $rows->count(),
            ]);
        }

        $query = Pinjaman::with(['anggota', 'pengaju.roles', 'dicairkanOleh:id,name', 'dibatalkanOleh:id,name', 'angsuran', 'pengajuanPercepatan.angsuranBaru'])
            ->where('status', self::TAHAP_STATUS[$tahap])
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id');

        // Tahap ketua: hanya yang belum diputus Ketua & bukan pengajuan mandiri Ketua.
        // Pencairan: seluruh pinjaman berstatus approved_ketua menunggu transfer Bendahara.
        if ($tahap === 'ketua') {
            $query->where('cair_oleh_bendahara', false);
        }

        $rows = $query->get();

        return response()->json([
            'tahap' => $tahap,
            'tab' => $tab,
            'data' => PinjamanResource::collection($rows)->resolve(),
            'total' => $rows->count(),
        ]);
    }

    /**
     * Preview simulasi keputusan (nominal/tenor usulan) + saldo kas.
     * Mirror Ketua\PinjamanController@preview + kontrak PreviewKeputusanResponse.
     *
     * @response 200 {"nominal": 1000000, "tenor_bulan": 3, "jadwal": [], "kas_saldo": 0, "kas_sisa": 0}
     */
    public function preview(Request $request, Pinjaman $pinjaman): JsonResponse
    {
        if (! $request->user()->hasAnyPermission(['pinjaman.tinjau-bendahara', 'pinjaman.approve-ketua'])) {
            abort(response()->json([
                'message' => 'Anda tidak memiliki akses melihat simulasi keputusan pinjaman.',
            ], 403));
        }

        $request->validate([
            'nominal' => ['nullable', 'numeric', 'min:1'],
            'tenor_bulan' => ['nullable', 'integer', 'min:1', 'max:120'],
        ]);

        $nominal = $request->nominal !== null
            ? (float) $request->nominal
            : (float) ($pinjaman->nominal_disetujui_bendahara ?? $pinjaman->nominal);

        try {
            $tenorFinal = $this->persetujuan->resolveTenor(
                $pinjaman,
                $nominal,
                $request->tenor_bulan !== null ? (int) $request->tenor_bulan : null,
                $pinjaman->tenor_disetujui_bendahara ?? $pinjaman->tenor_bulan
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $jadwal = $this->bunga->buatJadwal($nominal, $tenorFinal, (float) $pinjaman->persentase_bunga);
        $kasSaldo = (float) (KasKoperasi::first()?->saldo_bank ?? 0);

        return response()->json([
            'nominal' => $nominal,
            'tenor_bulan' => $tenorFinal,
            'tenor_maksimal' => $this->eligibilitas->tenorMaksimal($nominal),
            'jadwal' => $jadwal,
            'total_cicilan' => count($jadwal),
            'total_pokok' => array_sum(array_column($jadwal, 'nominal_pokok')),
            'total_bunga' => array_sum(array_column($jadwal, 'nominal_bunga')),
            'total_bayar' => array_sum(array_column($jadwal, 'total_bayar')),
            'cicilan_pertama' => $jadwal[0] ?? null,
            'cicilan_terakhir' => ! empty($jadwal) ? end($jadwal) : null,
            'cicilan_rata_rata' => count($jadwal) > 0
                ? round(array_sum(array_column($jadwal, 'total_bayar')) / count($jadwal), 2)
                : 0,
            'kas_saldo' => $kasSaldo,
            'kas_sisa' => $kasSaldo - $nominal,
        ]);
    }

    /**
     * Setujui pinjaman tahap berjalan (admin → bendahara → ketua/pencairan).
     * Mirror mock approvePinjaman: self-approval 403, status salah 409.
     *
     * @response 200 {"message": "Pengajuan diteruskan ke Bendahara.", "pinjaman": {"id": 1}}
     */
    public function approve(Request $request, Pinjaman $pinjaman): JsonResponse
    {
        $request->validate([
            'catatan' => ['required_without:bukti_pencairan', 'nullable', 'string', 'min:5', 'max:500'],
            'nominal' => ['nullable', 'numeric', 'min:1'],
            'tenor_bulan' => ['nullable', 'integer', 'min:1', 'max:120'],
            'tanggal_pencairan' => ['nullable', 'date', 'before_or_equal:today'],
            'bukti_pencairan' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $bolehCairMandiriBendahara = $pinjaman->status === 'approved_ketua'
            && ! $pinjaman->cair_oleh_bendahara
            && $pinjaman->disetujui_ketua_pada !== null;

        if (! $bolehCairMandiriBendahara) {
            $this->tolakBilaSelfApproval($request, $pinjaman);
        }

        $nominal = $request->nominal !== null ? (float) $request->nominal : null;
        $tenor = $request->tenor_bulan !== null ? (int) $request->tenor_bulan : null;

        try {
            $pesan = match ($pinjaman->status) {
                'diajukan' => $this->approveAdmin($request, $pinjaman),
                'approved_admin' => $this->approveBendahara($request, $pinjaman, $nominal, $tenor),
                'approved_bendahara' => $this->setujuiKetua($request, $pinjaman, $nominal, $tenor),
                'approved_ketua' => $this->cairkanBendaharaTahap($request, $pinjaman),
                default => throw new RuntimeException('Status pengajuan sudah berubah. Muat ulang antrean.'),
            };
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], $this->kodeKesalahanStatus($e));
        }

        $pinjaman->refresh()->loadMissing(['anggota', 'pengaju.roles', 'dicairkanOleh:id,name', 'dibatalkanOleh:id,name', 'angsuran', 'pengajuanPercepatan.angsuranBaru']);

        return response()->json([
            'message' => $pesan,
            'pinjaman' => (new PinjamanResource($pinjaman))->resolve(),
        ]);
    }

    private function approveAdmin(Request $request, Pinjaman $pinjaman): string
    {
        if (! $request->user()->can('pinjaman.tinjau-admin')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap verifikasi Sekretaris.');
        }

        $this->persetujuan->approveAdmin($pinjaman, $request->catatan);

        return 'Pengajuan diteruskan ke Bendahara.';
    }

    private function approveBendahara(Request $request, Pinjaman $pinjaman, ?float $nominal, ?int $tenor): string
    {
        if (! $request->user()->can('pinjaman.tinjau-bendahara')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap verifikasi Bendahara.');
        }

        $this->persetujuan->approveBendahara($pinjaman, $request->catatan, $nominal, $tenor);

        return $pinjaman->fresh()->status === 'approved_ketua'
            ? 'Pengajuan disetujui. Menunggu pencairan Bendahara di akhir bulan.'
            : 'Pengajuan disetujui. Menunggu keputusan Ketua.';
    }

    private function setujuiKetua(Request $request, Pinjaman $pinjaman, ?float $nominal, ?int $tenor): string
    {
        if ($pinjaman->cair_oleh_bendahara) {
            throw new RuntimeException('Pengajuan mandiri Ketua tidak disetujui melalui tahap Ketua.');
        }

        if (! $request->user()->can('pinjaman.approve-ketua')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap persetujuan Ketua.');
        }

        $this->persetujuan->approveKetua($pinjaman, $request->catatan, $nominal, $tenor);

        return 'Pinjaman disetujui Ketua. Pencairan dijadwalkan akhir bulan oleh Bendahara.';
    }

    private function cairkanBendaharaTahap(Request $request, Pinjaman $pinjaman): string
    {
        if (! $request->user()->can('pinjaman.cairkan')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap pencairan.');
        }

        $this->persetujuan->cairkanBendahara(
            pinjaman: $pinjaman,
            buktiTransfer: $request->file('bukti_pencairan'),
            tanggalPencairan: (string) ($request->input('tanggal_pencairan') ?: now()->toDateString()),
            catatan: $request->input('catatan'),
            aktorId: $request->user()->id,
        );

        return 'Pinjaman berhasil dicairkan.';
    }

    /**
     * Tolak pinjaman pada tahap berjalan (mirror mock rejectPinjaman).
     *
     * @response 200 {"message": "Pengajuan ditolak.", "pinjaman": {"id": 1}}
     */
    public function reject(Request $request, Pinjaman $pinjaman): JsonResponse
    {
        $request->validate([
            'catatan' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        $bolehCairMandiriBendahara = $pinjaman->status === 'approved_ketua'
            && ! $pinjaman->cair_oleh_bendahara
            && $pinjaman->disetujui_ketua_pada !== null;

        if (! $bolehCairMandiriBendahara) {
            $this->tolakBilaSelfApproval($request, $pinjaman);
        }

        try {
            $pesan = match ($pinjaman->status) {
                'diajukan' => $this->rejectAdmin($request, $pinjaman),
                'approved_admin' => $this->rejectBendahara($request, $pinjaman),
                'approved_bendahara' => $this->tolakKetua($request, $pinjaman),
                'approved_ketua' => $this->batalkanPencairan($request, $pinjaman),
                default => throw new RuntimeException('Status pengajuan sudah berubah. Muat ulang antrean.'),
            };
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], $this->kodeKesalahanStatus($e));
        }

        $pinjaman->refresh()->loadMissing(['anggota', 'pengaju.roles', 'dicairkanOleh:id,name', 'dibatalkanOleh:id,name', 'angsuran', 'pengajuanPercepatan.angsuranBaru']);

        return response()->json([
            'message' => $pesan,
            'pinjaman' => (new PinjamanResource($pinjaman))->resolve(),
        ]);
    }

    private function rejectAdmin(Request $request, Pinjaman $pinjaman): string
    {
        if (! $request->user()->can('pinjaman.tinjau-admin')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap verifikasi Sekretaris.');
        }

        $this->persetujuan->rejectAdmin($pinjaman, $request->catatan);

        return 'Pengajuan ditolak oleh Sekretaris.';
    }

    private function rejectBendahara(Request $request, Pinjaman $pinjaman): string
    {
        if (! $request->user()->can('pinjaman.tinjau-bendahara')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap verifikasi Bendahara.');
        }

        $this->persetujuan->rejectBendahara($pinjaman, $request->catatan);

        return 'Pengajuan ditolak oleh Bendahara.';
    }

    private function tolakKetua(Request $request, Pinjaman $pinjaman): string
    {
        // Jalur mandiri (cair oleh bendahara) tidak bisa ditolak ketua.
        if ($pinjaman->cair_oleh_bendahara) {
            if (! $request->user()->can('pinjaman.tinjau-bendahara')) {
                throw new RuntimeException('Anda tidak memiliki akses ke tahap pencairan.');
            }

            throw new RuntimeException('Pinjaman ini tidak dalam status menunggu pencairan Bendahara.');
        }

        if (! $request->user()->can('pinjaman.approve-ketua')) {
            throw new RuntimeException('Anda tidak memiliki akses ke tahap persetujuan Ketua.');
        }

        $this->persetujuan->rejectKetua($pinjaman, $request->catatan);

        return 'Pengajuan ditolak oleh Ketua.';
    }

    private function batalkanPencairan(Request $request, Pinjaman $pinjaman): string
    {
        if (! $request->user()->can('pinjaman.cairkan')) {
            throw new RuntimeException('Anda tidak memiliki akses untuk membatalkan pencairan.');
        }

        $this->persetujuan->batalkanPencairanBendahara($pinjaman, $request->catatan, $request->user()->id);

        return 'Pencairan pinjaman berhasil dibatalkan sebelum transfer.';
    }

    private function tolakBilaSelfApproval(Request $request, Pinjaman $pinjaman): void
    {
        $pengaju = $pinjaman->pengaju_user_id;
        $pemilik = $pinjaman->anggota?->user_id;

        if (($pengaju && $pengaju === $request->user()->id)
            || ($pemilik && $pemilik === $request->user()->id)) {
            abort(response()->json([
                'message' => 'Anda tidak dapat memproses pengajuan Anda sendiri.',
            ], 403));
        }
    }

    private function kodeKesalahanStatus(RuntimeException $e): int
    {
        return str_contains($e->getMessage(), 'Status pengajuan sudah berubah') ? 409 : 422;
    }
}
