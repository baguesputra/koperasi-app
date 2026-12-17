<?php

namespace App\Http\Controllers;

use App\Models\Anggota;
use App\Support\SafeFileResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnggotaBuktiResignController extends Controller
{
    public function show(Request $request, Anggota $anggota): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $pemilik = $user->anggota && (int) $user->anggota->id === (int) $anggota->id;
        $pengurus = $user->can('anggota.lihat') || $user->can('anggota.resign') || $user->can('pinjaman.cairkan');

        if (! $pemilik && ! $pengurus) {
            abort(403, 'Anda tidak berhak melihat bukti transfer pencairan resign ini.');
        }

        return SafeFileResponse::sendPrivateFile(
            $anggota->bukti_pencairan_resign_path,
            $anggota->bukti_pencairan_resign_nama_asli,
            $anggota->bukti_pencairan_resign_mime,
            'File bukti transfer tidak ditemukan.',
        );
    }
}
