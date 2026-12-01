<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\PengajuanLimit;
use App\Models\Pinjaman;
use App\Services\Pinjaman\EligibilitasPinjamanService;
use App\Services\Pinjaman\PengajuanLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class PengajuanLimitController extends Controller
{
    public function __construct(
        private PengajuanLimitService $service,
        private EligibilitasPinjamanService $eligibilitas,
    ) {}

    public function create(): Response
    {
        $anggota = auth()->user()->anggota;

        if ($this->hasLoanApplicationInProgress($anggota->id)) {
            abort(403, 'Pengajuan pinjaman sedang diproses.');
        }

        $cek = $this->eligibilitas->cekEligibilitasTambahLimit($anggota);

        $riwayat = PengajuanLimit::where('anggota_id', $anggota->id)
            ->latest('tanggal_pengajuan')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'limit_saat_ini' => (float) $p->limit_saat_ini,
                'limit_diminta' => (float) $p->limit_diminta,
                'limit_disetujui_bendahara' => $p->limit_disetujui_bendahara !== null ? (float) $p->limit_disetujui_bendahara : null,
                'limit_disetujui' => $p->limit_disetujui !== null ? (float) $p->limit_disetujui : null,
                'status' => $p->status,
                'catatan_bendahara' => $p->catatan_bendahara,
                'catatan_ketua' => $p->catatan_ketua,
                'tanggal_pengajuan' => $p->tanggal_pengajuan->format('d M Y'),
            ]);

        return Inertia::render('Portal/PengajuanLimit/Create', [
            'limitSaatIni' => (float) $cek['limit_saat_ini'],
            'bolehAjukan' => $cek['boleh'],
            'alasanTerkunci' => $cek['alasan'],
            'statusBadge' => $cek['status_badge'],
            'riwayat' => $riwayat,
        ]);
    }

    private function hasLoanApplicationInProgress(int $anggotaId): bool
    {
        return Pinjaman::where('anggota_id', $anggotaId)
            ->whereIn('status', ['diajukan', 'approved_admin', 'approved_bendahara'])
            ->exists();
    }

    public function cekNominal(Request $request): JsonResponse
    {
        $request->validate([
            'limit_diminta' => ['required', 'numeric', 'min:1'],
        ]);

        $anggota = auth()->user()->anggota;
        $limitDiminta = (float) $request->limit_diminta;
        $limitSaatIni = $this->eligibilitas->limitMaksimal($anggota);

        if ($limitDiminta <= $limitSaatIni) {
            return response()->json([
                'valid' => false,
                'pesan' => 'Harus lebih besar dari limit Anda saat ini (Rp '.number_format($limitSaatIni, 0, ',', '.').').',
            ]);
        }

        if ($limitDiminta > $this->eligibilitas->plafonTertinggiKoperasi()) {
            return response()->json([
                'valid' => false,
                'pesan' => 'Nominal yang diajukan melebihi batas kebijakan koperasi.',
            ]);
        }

        return response()->json([
            'valid' => true,
            'pesan' => null,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'limit_diminta' => ['required', 'numeric', 'min:1'],
            'keterangan' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $anggota = auth()->user()->anggota;

        if ($this->hasLoanApplicationInProgress($anggota->id)) {
            return back()->withErrors(['limit_diminta' => 'Pengajuan pinjaman sedang diproses.']);
        }

        $cek = $this->eligibilitas->cekEligibilitasTambahLimit($anggota);
        if (! $cek['boleh']) {
            return back()->withErrors(['limit_diminta' => $cek['alasan']]);
        }

        try {
            $this->service->ajukan(
                $anggota,
                (float) $request->limit_diminta,
                $request->keterangan
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['limit_diminta' => $e->getMessage()]);
        }

        return redirect()
            ->route('portal.dashboard')
            ->with('limit_terkirim', [
                'diminta' => (float) $request->limit_diminta,
                'limit_saat_ini' => (float) $this->eligibilitas->limitMaksimal($anggota),
            ]);
    }
}
