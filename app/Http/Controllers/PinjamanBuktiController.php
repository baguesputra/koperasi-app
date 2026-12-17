<?php

namespace App\Http\Controllers;

use App\Models\Pinjaman;
use App\Support\SafeFileResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PinjamanBuktiController extends Controller
{
    public function show(Request $request, Pinjaman $pinjaman): BinaryFileResponse
    {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        $pemilik = $user->anggota && (int) $user->anggota->id === (int) $pinjaman->anggota_id;
        $pengurus = $user->can('pinjaman.lihat') || $user->can('pinjaman.cairkan');

        if (! $pemilik && ! $pengurus) {
            abort(403, 'Anda tidak berhak melihat bukti transfer pencairan ini.');
        }

        return SafeFileResponse::sendPrivateFile(
            $pinjaman->bukti_pencairan_path,
            $pinjaman->bukti_pencairan_nama_asli,
            $pinjaman->bukti_pencairan_mime,
            'File bukti transfer tidak ditemukan.',
        );
    }
}
