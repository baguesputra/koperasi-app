<?php

namespace App\Http\Controllers;

use App\Exports\AnggotaTemplateExport;
use App\Http\Requests\ReaktivasiAnggotaRequest;
use App\Http\Requests\ResignAnggotaRequest;
use App\Http\Requests\StoreAnggotaRequest;
use App\Http\Requests\UpdateAnggotaRequest;
use App\Imports\AnggotaImport;
use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\SettingSimpanan;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Anggota\ReaktivasiService;
use App\Services\Anggota\ResignService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;

class AnggotaController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Anggota::query();

        if ($request->filled('cari')) {
            $cari = $request->string('cari');
            $query->where(function ($q) use ($cari) {
                $q->where('nama', 'like', "%{$cari}%")
                    ->orWhere('no_karyawan', 'like', "%{$cari}%");
            });
        }

        if ($request->filled('cabang')) {
            $query->where('cabang', $request->string('cabang'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $anggota = $query->with(['user', 'perusahaan', 'departemen', 'divisiMaster', 'jabatanMaster'])
            ->orderBy('nama')
            ->paginate(15)
            ->withQueryString()
            ->through(fn ($a) => [
                'id' => $a->id,
                'no_anggota' => $a->no_anggota,
                'nama' => $a->nama,
                'cabang' => $a->cabang,
                'unit_bisnis' => $a->unit_bisnis,
                'jabatan' => $a->jabatan,
                'perusahaan_id' => $a->perusahaan_id,
                'perusahaan' => $a->getRelationValue('perusahaan') ? ['id' => $a->getRelationValue('perusahaan')->id, 'nama' => $a->getRelationValue('perusahaan')->nama] : null,
                'departemen' => $a->getRelationValue('departemen') ? ['id' => $a->getRelationValue('departemen')->id, 'nama' => $a->getRelationValue('departemen')->nama] : null,
                'divisi_id' => $a->divisi_id,
                'divisiMaster' => $a->getRelationValue('divisiMaster') ? ['id' => $a->getRelationValue('divisiMaster')->id, 'nama' => $a->getRelationValue('divisiMaster')->nama] : null,
                'jabatanMaster' => $a->getRelationValue('jabatanMaster') ? ['id' => $a->getRelationValue('jabatanMaster')->id, 'nama' => $a->getRelationValue('jabatanMaster')->nama] : null,
                'status' => $a->status,
                'lama_keanggotaan_tahun' => round($a->lama_keanggotaan_tahun, 1),
                'tanggal_mulai_kerja' => $a->tanggal_mulai_kerja?->format('Y-m-d'),
                'tanggal_jadi_anggota' => $a->tanggal_jadi_anggota?->format('Y-m-d'),
                'limit_custom' => $a->limit_custom,
                'limit_custom_keterangan' => $a->limit_custom_keterangan,
                'no_karyawan' => $a->no_karyawan,
                'department' => $a->department,
                'no_hp' => $a->no_hp,
                'alamat' => $a->alamat,
                'foto_url' => $a->foto_url,
                'status_pencairan_resign' => $a->status_pencairan_resign,
                'tanggal_pencairan_resign' => $a->tanggal_pencairan_resign?->format('d M Y'),
                'bukti_pencairan_resign_url' => $a->bukti_pencairan_resign_path
                    ? route('anggota.bukti-pencairan-resign', $a->id)
                    : null,
                'user' => $a->user ? [
                    'id' => $a->user->id,
                    'email' => $a->user->email,
                ] : null,
            ]);

        $statistik = Anggota::query()
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'aktif' THEN 1 ELSE 0 END) as aktif,
                SUM(CASE WHEN status = 'nonaktif' THEN 1 ELSE 0 END) as nonaktif,
                SUM(CASE WHEN status IN ('resign', 'resign_menunggu') THEN 1 ELSE 0 END) as resign
            ")
            ->first();

        return Inertia::render('Anggota/Index', [
            'anggota' => $anggota,
            'statistik' => [
                'total' => (int) $statistik->total,
                'aktif' => (int) $statistik->aktif,
                'nonaktif' => (int) $statistik->nonaktif,
                'resign' => (int) $statistik->resign,
            ],
            'filters' => $request->only(['cari', 'cabang', 'status']),
            'daftarCabang' => Config::get('cabang'),
        ]);
    }

    public function store(StoreAnggotaRequest $request)
    {
        DB::transaction(function () use ($request) {
            $user = User::create([
                'name' => $request->nama,
                'no_karyawan' => $request->no_karyawan,
                'email' => $request->email,
                // Login lokal dihapus (SSO-only): tanpa password yang bisa ditebak.
                'password' => Hash::make(Str::random(32)),
                'harus_ganti_password' => false,
            ]);
            $user->assignRole('anggota');

            // `email` hanya milik akun User; tabel anggota tidak punya kolom ini,
            // jadi keluarkan dari payload sebelum mass-assign ke Anggota (cegah 500).
            $dataAnggota = $request->validated();
            unset($dataAnggota['email']);

            $anggota = Anggota::create([
                ...$dataAnggota,
                'user_id' => $user->id,
                'no_anggota' => Anggota::generateNoAnggota(),
                'status' => 'aktif',
            ]);

            Simpanan::create([
                'anggota_id' => $anggota->id,
                'jenis' => 'pokok',
                'jumlah' => SettingSimpanan::where('jenis', 'pokok')->value('nominal') ?? 50_000,
                'bulan_periode' => now()->format('Y-m'),
                'tanggal_input' => now(),
                'input_by' => auth()->id(),
            ]);
        });

        return redirect()->route('anggota.index')
            ->with('status', 'Anggota berhasil ditambahkan beserta akun login (login via SSO).');
    }

    public function update(UpdateAnggotaRequest $request, Anggota $anggota)
    {
        if ((int) $anggota->user_id === (int) $request->user()->id) {
            abort(403, 'Anda tidak dapat mengubah data keanggotaan atau limit khusus milik Anda sendiri.');
        }

        $limitCustomLama = $anggota->limit_custom;

        $anggota->update($request->validated());

        if ($limitCustomLama != $request->limit_custom) {
            AuditLog::catat(
                'update_limit_custom_anggota',
                "Limit khusus untuk {$anggota->nama} diubah menjadi ".
                    ($request->limit_custom ? 'Rp '.number_format($request->limit_custom, 0, ',', '.') : 'dihapus (kembali ke aturan umum)').
                    ". Alasan: {$request->limit_custom_keterangan}",
                ['limit_custom' => $limitCustomLama],
                ['limit_custom' => $request->limit_custom, 'keterangan' => $request->limit_custom_keterangan]
            );
        }

        return redirect()->route('anggota.index')
            ->with('status', 'Data anggota berhasil diperbarui.');
    }

    public function ringkasanResign(Anggota $anggota, ResignService $resignService)
    {
        return response()->json([
            'anggota' => [
                'id' => $anggota->id,
                'no_anggota' => $anggota->no_anggota,
                'no_karyawan' => $anggota->no_karyawan,
                'nama' => $anggota->nama,
                'cabang' => $anggota->cabang,
                'status' => $anggota->status,
            ],
            'ringkasan' => $resignService->ringkasan($anggota),
        ]);
    }

    public function resign(ResignAnggotaRequest $request, Anggota $anggota, ResignService $resignService)
    {
        $rekeningTujuan = $request->filled('rekening_bank') || $request->filled('rekening_nomor')
            ? [
                'nama_bank' => $request->input('rekening_bank'),
                'no_rekening' => $request->input('rekening_nomor'),
                'atas_nama' => $request->input('rekening_atas_nama'),
            ]
            : null;

        try {
            $resignService->proses(
                $anggota,
                $request->string('alasan_resign')->toString(),
                $request->date('tanggal_resign')->format('Y-m-d'),
                $request->user(),
                $rekeningTujuan,
            );
        } catch (\RuntimeException $e) {
            return back()->withErrors(['alasan_resign' => $e->getMessage()]);
        }

        $anggota->refresh();
        if ($anggota->status === 'resign_menunggu') {
            $pesan = $anggota->status_pencairan_resign === 'menunggu'
                ? "Resign {$anggota->nama} menunggu pelunasan cicilan akhir. Pengembalian saldo tabungan masuk ke antrean Pencairan Dana Bendahara."
                : "Resign {$anggota->nama} menunggu pelunasan cicilan akhir. Rincian dikirim via WhatsApp.";
        } elseif ($anggota->status_pencairan_resign === 'menunggu') {
            $pesan = "Resign {$anggota->nama} diproses. Pengembalian simpanan/tabungan menunggu pencairan Bendahara di Pusat Persetujuan.";
        } else {
            $pesan = "Anggota {$anggota->nama} berhasil di-resign. Slip penyelesaian tersedia di detail.";
        }

        return redirect()->route('anggota.index')->with('status', $pesan);
    }

    public function aktifkanKembali(ReaktivasiAnggotaRequest $request, Anggota $anggota, ReaktivasiService $service)
    {
        try {
            $service->proses(
                $anggota,
                $request->string('alasan_reaktivasi')->toString(),
                $request->user()
            );
        } catch (\RuntimeException $e) {
            return back()->withErrors(['alasan_reaktivasi' => $e->getMessage()]);
        }

        return redirect()->route('anggota.index')
            ->with('status', "Anggota {$anggota->nama} berhasil diaktifkan kembali.");
    }

    public function slipResign(Anggota $anggota)
    {
        abort_unless(in_array($anggota->status, ['resign', 'resign_menunggu'], true), 404, 'Slip hanya tersedia untuk anggota yang sudah resign.');

        $pdf = Pdf::loadView('anggota.slip_resign', $anggota->dataSlipResign());

        return $pdf->download('slip-resign-'.$anggota->no_karyawan.'.pdf');
    }

    public function downloadTemplate()
    {
        return Excel::download(new AnggotaTemplateExport, 'template-import-anggota.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => [
                'required',
                'file',
                'mimes:xlsx,xls',
                'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel',
                'max:2048',
            ],
        ]);

        $import = new AnggotaImport;
        Excel::import($import, $request->file('file'));

        return back()->with([
            'importBerhasil' => $import->berhasil,
            'importGagal' => $import->gagal,
        ]);
    }

    public function importIndex(): Response
    {
        return Inertia::render('Anggota/Import');
    }
}
