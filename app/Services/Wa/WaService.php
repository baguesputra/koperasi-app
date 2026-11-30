<?php

namespace App\Services\Wa;

use App\Jobs\KirimWaJob;
use App\Models\Anggota;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

class WaService
{
    public static function keAnggota(?Anggota $anggota, string $event, string $pesan): void
    {
        KirimWaJob::dispatch($anggota?->no_hp, $anggota?->id, $event, $pesan);
    }

    public static function keAnggotaDokumen(?Anggota $anggota, string $event, string $pesan, string $fileBytes, string $filename, string $mimetype = 'application/pdf'): void
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: 'pdf');
        $path = 'wa/'.uniqid('wa_', true).'.'.$ext;
        Storage::disk('local')->put($path, $fileBytes);

        KirimWaJob::dispatch($anggota?->no_hp, $anggota?->id, $event, $pesan, [
            'path' => $path,
            'filename' => $filename,
            'mimetype' => $mimetype,
        ]);
    }

    /**
     * Kirim notifikasi WhatsApp ke pengurus berdasarkan peran yang bertugas.
     *
     * @param  string|callable(User, string): string  $pesanBuilder
     * @param  string|array<int, string>  $roles
     */
    public static function kePengurus(
        string $event,
        string|callable $pesanBuilder,
        string|array $roles = ['bendahara', 'ketua_koperasi'],
        ?int $kecualiUserId = null,
    ): void {
        $daftarRole = array_values(array_filter((array) $roles));
        if ($daftarRole === []) {
            return;
        }

        $labelMap = [
            'sekretaris' => 'Sekretaris Koperasi',
            'bendahara' => 'Bendahara Koperasi',
            'ketua_koperasi' => 'Ketua Koperasi',
        ];

        User::role($daftarRole)
            ->when($kecualiUserId !== null, fn ($q) => $q->where('id', '!=', $kecualiUserId))
            ->whereHas('anggota', fn ($q) => $q->whereNotNull('no_hp'))
            ->with(['anggota', 'roles'])
            ->get()
            ->each(function (User $user) use ($event, $pesanBuilder, $daftarRole, $labelMap) {
                $jabatan = 'Pengurus Koperasi';
                foreach ($daftarRole as $role) {
                    if ($user->hasRole($role) && isset($labelMap[$role])) {
                        $jabatan = $labelMap[$role];
                        break;
                    }
                }

                $pesan = is_callable($pesanBuilder)
                    ? $pesanBuilder($user, $jabatan)
                    : $pesanBuilder;

                KirimWaJob::dispatch($user->anggota->no_hp, $user->anggota->id, $event, $pesan);
            });
    }
}
