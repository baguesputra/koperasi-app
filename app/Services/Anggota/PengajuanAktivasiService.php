<?php

namespace App\Services\Anggota;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\PengajuanAktivasi;
use App\Models\SettingSimpanan;
use App\Models\Simpanan;
use App\Models\User;
use App\Services\Keuangan\JurnalKasService;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PengajuanAktivasiService
{
    public function __construct(private JurnalKasService $jurnalKas) {}

    public function ajukan(Anggota $anggota, bool $dataBenar, bool $setujuSyarat, ?int $aktorId = null): PengajuanAktivasi
    {
        if (! $dataBenar || ! $setujuSyarat) {
            throw new RuntimeException('Konfirmasi kebenaran data dan persetujuan syarat wajib dicentang.');
        }

        $versi = config('syarat_aktivasi.versi');

        ['pengajuan' => $pengajuan, 'anggota' => $anggotaLocked] = DB::transaction(function () use ($anggota, $versi, $aktorId) {
            $anggotaLocked = Anggota::lockForUpdate()->findOrFail($anggota->id);

            if ($anggotaLocked->status === 'aktif') {
                throw new RuntimeException('Keanggotaan Anda sudah aktif.');
            }

            if ($anggotaLocked->status === 'resign') {
                throw new RuntimeException('Akun resign tidak dapat mengajukan aktivasi mandiri. Hubungi Sekretaris koperasi.');
            }

            $berjalan = PengajuanAktivasi::where('anggota_id', $anggotaLocked->id)
                ->where('status', 'diajukan')
                ->exists();

            if ($berjalan) {
                throw new RuntimeException('Pengajuan aktivasi Anda masih diproses. Tunggu keputusan Ketua.');
            }

            $pengajuan = PengajuanAktivasi::create([
                'anggota_id' => $anggotaLocked->id,
                'status' => 'diajukan',
                'versi_syarat' => $versi,
                'data_benar' => true,
                'setuju_syarat' => true,
                'tanggal_pengajuan' => now(),
            ]);

            AuditLog::catat(
                'aktivasi_diajukan',
                "Pengajuan aktivasi keanggotaan untuk {$anggotaLocked->nama} ({$anggotaLocked->no_karyawan}) diajukan. Versi syarat: {$versi}",
                ['status' => $anggotaLocked->status],
                ['pengajuan_id' => $pengajuan->id, 'status' => 'diajukan', 'versi_syarat' => $versi],
                $aktorId
            );

            return ['pengajuan' => $pengajuan, 'anggota' => $anggotaLocked];
        });

        WaService::keAnggota(
            $anggotaLocked,
            'aktivasi_diajukan',
            WaPesan::susun(
                $anggotaLocked->nama,
                $anggotaLocked->no_karyawan,
                'Pengajuan aktivasi keanggotaan Bapak/Ibu telah kami terima pada '.WaPesan::tanggal(now()).".\n\n"
                ."Status : *Dalam Proses Verifikasi Pengurus Koperasi*\n\n"
                .'Pemberitahuan hasil verifikasi akan disampaikan melalui WhatsApp ini.',
                perihal: 'PENERIMAAN PENGAJUAN AKTIVASI KEANGGOTAAN',
            )
        );

        WaService::kePengurus(
            'aktivasi_diajukan',
            fn (User $user, string $jabatan) => WaPesan::susun(
                $user->anggota->nama,
                null,
                "Terdapat pengajuan aktivasi keanggotaan baru dengan rincian berikut:\n\n"
                .WaPesan::rincian([
                    'Pemohon' => $anggotaLocked->nama,
                    'No. Karyawan' => $anggotaLocked->no_karyawan,
                    'Tanggal Pengajuan' => WaPesan::tanggal(now()),
                ])
                ."\n\nMohon melakukan peninjauan melalui Sistem Informasi Koperasi Karyawan.",
                perihal: 'VERIFIKASI PENGAJUAN AKTIVASI KEANGGOTAAN',
                jabatan: $jabatan,
            ),
            roles: 'ketua_koperasi',
            kecualiUserId: $anggotaLocked->user_id,
        );

        return $pengajuan;
    }

    public function setujui(PengajuanAktivasi $pengajuan, string $catatan, ?int $aktorId = null): void
    {
        if ($pengajuan->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat disetujui.');
        }

        DB::transaction(function () use ($pengajuan, $catatan, $aktorId) {
            $anggota = Anggota::lockForUpdate()->findOrFail($pengajuan->anggota_id);
            $pengajuanLocked = PengajuanAktivasi::lockForUpdate()->findOrFail($pengajuan->id);

            if ($aktorId !== null && $anggota->user_id && (int) $anggota->user_id === $aktorId) {
                throw new RuntimeException('Anda tidak dapat menyetujui pengajuan aktivasi akun Anda sendiri.');
            }

            if ($pengajuanLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat disetujui.');
            }

            if ($anggota->status === 'aktif') {
                throw new RuntimeException("Anggota {$anggota->nama} sudah aktif.");
            }

            $pengajuanLocked->update(['status' => 'disetujui', 'catatan_ketua' => $catatan]);
            $anggota->update([
                'status' => 'aktif',
                'tanggal_jadi_anggota' => now(),
            ]);

            if ($anggota->user_id) {
                User::where('id', $anggota->user_id)->update(['status' => 'aktif']);
            }

            $this->catatSimpananPokok($anggota, $aktorId ?? $anggota->user_id);

            AuditLog::catat(
                'aktivasi_disetujui',
                "Aktivasi keanggotaan {$anggota->nama} ({$anggota->no_karyawan}) disetujui Ketua. Simpanan pokok tercatat otomatis.",
                ['status' => 'diajukan'],
                ['status' => 'disetujui', 'catatan_ketua' => $catatan],
                $aktorId
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        WaService::keAnggota(
            $pengajuan->anggota,
            'aktivasi_disetujui',
            WaPesan::susun(
                $pengajuan->anggota->nama,
                $pengajuan->anggota->no_karyawan,
                "Pengajuan aktivasi keanggotaan Bapak/Ibu telah *DISETUJUI* oleh Pengurus Koperasi dan Simpanan Pokok telah tercatat.\n\n"
                .'Fasilitas pengajuan pinjaman tersedia setelah genap 6 bulan masa keanggotaan atau setelah pelunasan Simpanan Wajib 6 bulan di muka melalui Pengurus Koperasi.',
                perihal: 'PERSETUJUAN AKTIVASI KEANGGOTAAN',
            )
        );
    }

    public function tolak(PengajuanAktivasi $pengajuan, string $catatan, ?int $aktorId = null): void
    {
        if ($pengajuan->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak.');
        }

        DB::transaction(function () use ($pengajuan, $catatan, $aktorId) {
            $pengajuanLocked = PengajuanAktivasi::with('anggota')->lockForUpdate()->findOrFail($pengajuan->id);

            if ($aktorId !== null && $pengajuanLocked->anggota?->user_id && (int) $pengajuanLocked->anggota->user_id === $aktorId) {
                throw new RuntimeException('Anda tidak dapat menolak pengajuan aktivasi akun Anda sendiri.');
            }

            if ($pengajuanLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak.');
            }

            $pengajuanLocked->update(['status' => 'ditolak', 'catatan_ketua' => $catatan]);

            AuditLog::catat(
                'aktivasi_ditolak',
                "Pengajuan aktivasi keanggotaan untuk {$pengajuanLocked->anggota->nama} ({$pengajuanLocked->anggota->no_karyawan}) ditolak Ketua.",
                ['status' => 'diajukan'],
                ['status' => 'ditolak', 'catatan_ketua' => $catatan],
                $aktorId
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        WaService::keAnggota(
            $pengajuan->anggota,
            'aktivasi_ditolak',
            WaPesan::susun(
                $pengajuan->anggota->nama,
                $pengajuan->anggota->no_karyawan,
                "Pengajuan aktivasi keanggotaan Bapak/Ibu *TIDAK DISETUJUI* oleh Pengurus Koperasi.\n\n"
                .WaPesan::rincian([
                    'Catatan' => $catatan,
                ])
                ."\n\nBapak/Ibu dapat memperbarui data dan mengajukan ulang melalui Portal Anggota, atau menghubungi Pengurus Koperasi untuk informasi lebih lanjut.",
                perihal: 'HASIL PENGAJUAN AKTIVASI KEANGGOTAAN',
            )
        );
    }

    private function catatSimpananPokok(Anggota $anggota, ?int $aktorId): void
    {
        $nominalPokok = SettingSimpanan::where('jenis', 'pokok')->value('nominal') ?? 50_000;

        $simpanan = Simpanan::firstOrCreate(
            ['anggota_id' => $anggota->id, 'jenis' => 'pokok'],
            [
                'jumlah' => $nominalPokok,
                'bulan_periode' => now()->format('Y-m'),
                'tanggal_input' => now(),
                'input_by' => $aktorId,
            ]
        );

        if (! $simpanan->wasRecentlyCreated) {
            return;
        }

        $this->jurnalKas->catat(
            tipe: 'masuk',
            kategori: 'simpanan_pokok_masuk',
            kantong: 'simpanan',
            jumlah: (float) $nominalPokok,
            keterangan: "Simpanan pokok {$anggota->nama} (aktivasi)",
            referensiId: $anggota->id,
            tanggal: now()->format('Y-m-d'),
            userId: $aktorId ?? $anggota->user_id ?? 1,
            subJudul: 'Simpanan pokok masuk',
        );
    }
}
