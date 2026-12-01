<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Anggota;
use App\Models\RekeningAnggota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfilController extends Controller
{
    public function index(): Response
    {
        $anggota = auth()->user()->anggota;
        $anggota->loadMissing(['perusahaan', 'departemen', 'divisiMaster', 'jabatanMaster']);

        return Inertia::render('Portal/Profil', [
            'anggota' => [
                'nama' => $anggota->nama,
                'no_anggota' => $anggota->no_anggota,
                'no_karyawan' => $anggota->no_karyawan,
                'status' => $anggota->status,
                'foto_url' => $anggota->foto_url,
                'lama_keanggotaan_label' => Anggota::formatLamaKeanggotaan($anggota->tanggal_jadi_anggota),
                'cabang' => $anggota->cabang,
                'unit_bisnis' => $anggota->unit_bisnis,
                'jabatan' => $anggota->getRelationValue('jabatanMaster')?->nama ?? $anggota->jabatan,
                'perusahaan' => $anggota->getRelationValue('perusahaan')?->nama,
                'departemen' => $anggota->getRelationValue('departemen')?->nama ?? $anggota->department,
                'divisi' => $anggota->getRelationValue('divisiMaster')?->nama,
                'tanggal_mulai_kerja' => $anggota->tanggal_mulai_kerja?->format('d M Y'),
                'tanggal_jadi_anggota' => $anggota->tanggal_jadi_anggota?->format('d M Y'),
                'no_hp' => $anggota->no_hp,
                'alamat' => $anggota->alamat,
                'gate_synced_at' => $anggota->gate_synced_at
                    ? $anggota->gate_synced_at->copy()->timezone('Asia/Makassar')->format('d M Y, H:i').' WITA'
                    : null,
                'email' => auth()->user()->email,
            ],
            'rekening' => $anggota->rekening()
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->get(['id', 'nama_bank', 'no_rekening', 'atas_nama', 'is_default']),
        ]);
    }

    public function storeRekening(Request $request): RedirectResponse
    {
        $validated = $this->validateRekening($request);
        $anggota = auth()->user()->anggota;

        DB::transaction(function () use ($anggota, $validated, $request) {
            $jumlahRekening = $anggota->rekening()->count();
            $jadikanUtama = $jumlahRekening === 0 || $request->boolean('is_default');

            if ($jadikanUtama) {
                $anggota->rekening()->update(['is_default' => false]);
            }

            $anggota->rekening()->create([
                'nama_bank' => trim($validated['nama_bank']),
                'no_rekening' => trim($validated['no_rekening']),
                'atas_nama' => trim($validated['atas_nama']),
                'is_default' => $jadikanUtama,
            ]);
        });

        return back()->with('status', 'Rekening pencairan berhasil ditambahkan.');
    }

    public function updateRekening(Request $request, RekeningAnggota $rekening): RedirectResponse
    {
        $anggota = auth()->user()->anggota;

        if ($rekening->anggota_id !== $anggota->id) {
            abort(403);
        }

        $validated = $this->validateRekening($request);

        DB::transaction(function () use ($anggota, $rekening, $validated, $request) {
            $payload = [
                'nama_bank' => trim($validated['nama_bank']),
                'no_rekening' => trim($validated['no_rekening']),
                'atas_nama' => trim($validated['atas_nama']),
            ];

            if ($request->boolean('is_default') && ! $rekening->is_default) {
                $anggota->rekening()->whereKeyNot($rekening->id)->update(['is_default' => false]);
                $payload['is_default'] = true;
            }

            $rekening->update($payload);
        });

        return back()->with('status', 'Data rekening berhasil diperbarui.');
    }

    public function setDefaultRekening(RekeningAnggota $rekening): RedirectResponse
    {
        $anggota = auth()->user()->anggota;

        if ($rekening->anggota_id !== $anggota->id) {
            abort(403);
        }

        DB::transaction(function () use ($anggota, $rekening) {
            $anggota->rekening()->whereKeyNot($rekening->id)->update(['is_default' => false]);
            $rekening->update(['is_default' => true]);
        });

        return back()->with('status', 'Rekening utama berhasil diperbarui.');
    }

    public function destroyRekening(RekeningAnggota $rekening): RedirectResponse
    {
        $anggota = auth()->user()->anggota;

        if ($rekening->anggota_id !== $anggota->id) {
            abort(403);
        }

        DB::transaction(function () use ($anggota, $rekening) {
            $wasDefault = $rekening->is_default;
            $rekening->delete();

            if ($wasDefault) {
                $anggota->rekening()->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });

        return back()->with('status', 'Rekening pencairan berhasil dihapus.');
    }

    private function validateRekening(Request $request): array
    {
        return $request->validate([
            'nama_bank' => ['required', 'string', 'max:100'],
            'no_rekening' => ['required', 'string', 'max:50', 'regex:/^[0-9\s\-]{5,35}$/'],
            'atas_nama' => ['required', 'string', 'max:100'],
            'is_default' => ['sometimes', 'boolean'],
        ], [
            'nama_bank.required' => 'Nama bank wajib diisi.',
            'no_rekening.required' => 'Nomor rekening wajib diisi.',
            'no_rekening.regex' => 'Nomor rekening hanya boleh berisi angka, spasi, atau tanda hubung (minimal 5 digit).',
            'atas_nama.required' => 'Nama pemilik rekening (a.n.) wajib diisi.',
        ]);
    }
}
