<?php

namespace App\Services\Pinjaman;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\PengajuanLimit;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PengajuanLimitService
{
    public function __construct(private EligibilitasPinjamanService $eligibilitas) {}

    private function tolakBilaSelfApproval(PengajuanLimit $pengajuan, ?int $aktorId = null): void
    {
        $aktorId ??= auth()->id();
        $pengajuan->loadMissing('anggota');
        if ($aktorId !== null && $pengajuan->anggota?->user_id !== null && (int) $pengajuan->anggota->user_id === (int) $aktorId) {
            throw new RuntimeException('Anda tidak dapat memproses pengajuan limit milik sendiri.');
        }
    }

    public function ajukan(Anggota $anggota, float $limitDiminta, string $keterangan): PengajuanLimit
    {
        $anggota->loadMissing('user');
        $mandiriBendahara = $anggota->user?->hasRole('bendahara') && ! $anggota->user->hasRole('ketua_koperasi');
        $statusAwal = $mandiriBendahara ? 'approved_bendahara' : 'diajukan';

        $hasil = DB::transaction(function () use ($anggota, $limitDiminta, $keterangan, $mandiriBendahara, $statusAwal) {
            $anggotaLocked = Anggota::with('user')->lockForUpdate()->findOrFail($anggota->id);
            $cek = $this->eligibilitas->cekEligibilitasTambahLimit($anggotaLocked);
            if (! $cek['boleh']) {
                throw new RuntimeException($cek['alasan']);
            }

            $limitSaatIni = $cek['limit_saat_ini'];

            if ($limitDiminta <= $limitSaatIni) {
                throw new RuntimeException('Limit yang diajukan harus lebih besar dari limit Anda saat ini: Rp '.number_format($limitSaatIni, 0, ',', '.'));
            }

            $plafonMaksimalKoperasi = $cek['plafon_koperasi'];
            if ($limitDiminta > $plafonMaksimalKoperasi) {
                throw new RuntimeException('Nominal yang diajukan melebihi batas kebijakan koperasi.');
            }

            $pengajuan = PengajuanLimit::create([
                'anggota_id' => $anggotaLocked->id,
                'limit_saat_ini' => $limitSaatIni,
                'limit_diminta' => $limitDiminta,
                'limit_disetujui_bendahara' => $mandiriBendahara ? $limitDiminta : null,
                'catatan_bendahara' => $mandiriBendahara ? 'Diajukan mandiri oleh Bendahara' : null,
                'keterangan' => $keterangan,
                'status' => $statusAwal,
                'tanggal_pengajuan' => now(),
            ]);

            AuditLog::catat(
                aksi: 'limit_diajukan',
                keterangan: "Pengajuan kenaikan limit untuk {$anggotaLocked->nama} ({$anggotaLocked->no_karyawan}) diajukan. Limit saat ini: ".WaPesan::rupiah($limitSaatIni).', diminta: '.WaPesan::rupiah($limitDiminta)
                    .($mandiriBendahara ? ' (pengajuan mandiri Bendahara: langsung ke Ketua).' : ''),
                dataLama: null,
                dataBaru: [
                    'pengajuan_id' => $pengajuan->id,
                    'anggota_id' => $anggotaLocked->id,
                    'limit_saat_ini' => $limitSaatIni,
                    'limit_diminta' => $limitDiminta,
                    'keterangan' => $keterangan,
                    'status' => $statusAwal,
                ]
            );

            return ['pengajuan' => $pengajuan, 'limit_saat_ini' => $limitSaatIni, 'anggota' => $anggotaLocked];
        });

        /** @var PengajuanLimit $pengajuan */
        $pengajuan = $hasil['pengajuan'];
        $limitSaatIni = $hasil['limit_saat_ini'];
        /** @var Anggota $anggotaLocked */
        $anggotaLocked = $hasil['anggota'];

        WaService::keAnggota(
            $anggotaLocked,
            'limit_diajukan',
            WaPesan::susun(
                $anggotaLocked->nama,
                $anggotaLocked->no_karyawan,
                'Pengajuan kenaikan limit pinjaman Bapak/Ibu telah kami terima pada '.WaPesan::tanggal(now())." dengan rincian berikut:\n\n"
                .WaPesan::rincian([
                    'Limit Saat Ini' => WaPesan::rupiah($limitSaatIni),
                    'Limit Diajukan' => WaPesan::rupiah($limitDiminta),
                    'Keterangan' => $keterangan,
                ])
                ."\n\nStatus : *Dalam Proses Verifikasi Pengurus Koperasi*\n\n"
                .'Pemberitahuan hasil pengajuan akan disampaikan melalui WhatsApp ini.',
                perihal: 'PENERIMAAN PENGAJUAN KENAIKAN LIMIT',
            )
        );

        WaService::kePengurus(
            'limit_diajukan',
            fn (User $user, string $jabatan) => WaPesan::susun(
                $user->anggota->nama,
                null,
                "Terdapat pengajuan kenaikan limit pinjaman yang memerlukan verifikasi dengan rincian berikut:\n\n"
                .WaPesan::rincian([
                    'Pemohon' => $anggotaLocked->nama,
                    'No. Karyawan' => $anggotaLocked->no_karyawan,
                    'Limit Saat Ini' => WaPesan::rupiah($limitSaatIni),
                    'Limit Diajukan' => WaPesan::rupiah($limitDiminta),
                    'Keterangan' => $keterangan,
                ])
                ."\n\nMohon melakukan verifikasi melalui Sistem Informasi Koperasi Karyawan.",
                perihal: 'VERIFIKASI PENGAJUAN KENAIKAN LIMIT',
                jabatan: $jabatan,
            ),
            roles: $mandiriBendahara ? 'ketua_koperasi' : 'bendahara',
            kecualiUserId: $anggotaLocked->user_id,
        );

        return $pengajuan;
    }

    public function approveBendahara(PengajuanLimit $pengajuan, float $nominal, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat diverifikasi Bendahara.');
        }

        if ($nominal <= (float) $pengajuan->limit_saat_ini) {
            throw new RuntimeException('Nominal total limit disetujui harus lebih besar dari limit saat ini (Rp '.number_format($pengajuan->limit_saat_ini, 0, ',', '.').').');
        }

        $mandiriKetua = false;
        DB::transaction(function () use ($pengajuan, $nominal, $catatan, &$mandiriKetua) {
            $anggotaLocked = Anggota::with('user')->lockForUpdate()->findOrFail($pengajuan->anggota_id);
            $pengajuanLocked = PengajuanLimit::lockForUpdate()->findOrFail($pengajuan->id);

            if ($pengajuanLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat diverifikasi Bendahara.');
            }

            if ($nominal <= (float) $pengajuanLocked->limit_saat_ini) {
                throw new RuntimeException('Nominal total limit disetujui harus lebih besar dari limit saat ini (Rp '.number_format($pengajuanLocked->limit_saat_ini, 0, ',', '.').').');
            }

            $mandiriKetua = $anggotaLocked->user?->hasRole('ketua_koperasi') ?? false;

            if ($mandiriKetua) {
                $limitLama = $anggotaLocked->limit_custom;
                $catatanKetua = 'Disetujui tanpa self-approval Ketua (diverifikasi Bendahara)';
                $pengajuanLocked->update([
                    'status' => 'disetujui',
                    'limit_disetujui_bendahara' => $nominal,
                    'limit_disetujui' => $nominal,
                    'catatan_bendahara' => $catatan,
                    'catatan_ketua' => $catatanKetua,
                ]);

                $anggotaLocked->update(['limit_custom' => $nominal]);

                AuditLog::catat(
                    'setujui_pengajuan_limit',
                    "Limit khusus Ketua ({$anggotaLocked->nama}) disetujui langsung melalui verifikasi Bendahara menjadi Rp ".number_format($nominal, 0, ',', '.'),
                    ['limit_custom' => $limitLama, 'status' => 'diajukan'],
                    ['limit_custom' => $nominal, 'status' => 'disetujui', 'catatan_bendahara' => $catatan]
                );

                return;
            }

            $pengajuanLocked->update([
                'status' => 'approved_bendahara',
                'limit_disetujui_bendahara' => $nominal,
                'catatan_bendahara' => $catatan,
            ]);

            AuditLog::catat(
                'limit_setujui_bendahara',
                "Pengajuan limit #{$pengajuanLocked->id} ({$anggotaLocked->nama}) disetujui Bendahara sebesar ".WaPesan::rupiah($nominal).' dari diminta '.WaPesan::rupiah($pengajuanLocked->limit_diminta),
                ['status' => 'diajukan'],
                ['status' => 'approved_bendahara', 'limit_disetujui_bendahara' => $nominal, 'catatan_bendahara' => $catatan]
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        if ($mandiriKetua) {
            WaService::keAnggota(
                $pengajuan->anggota,
                'limit_disetujui',
                $this->pesanDisetujui($pengajuan, $nominal)
            );
        }
    }

    public function rejectBendahara(PengajuanLimit $pengajuan, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak Bendahara.');
        }

        DB::transaction(function () use ($pengajuan, $catatan) {
            $anggotaLocked = Anggota::lockForUpdate()->findOrFail($pengajuan->anggota_id);
            $pengajuanLocked = PengajuanLimit::lockForUpdate()->findOrFail($pengajuan->id);

            if ($pengajuanLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak Bendahara.');
            }

            $pengajuanLocked->update(['status' => 'ditolak', 'catatan_bendahara' => $catatan]);

            AuditLog::catat(
                aksi: 'limit_tolak_bendahara',
                keterangan: "Pengajuan kenaikan limit untuk {$anggotaLocked->nama} ({$anggotaLocked->no_karyawan}) ditolak Bendahara. Diminta: ".WaPesan::rupiah($pengajuanLocked->limit_diminta),
                dataLama: ['status' => 'diajukan'],
                dataBaru: ['status' => 'ditolak', 'catatan_bendahara' => $catatan]
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        WaService::keAnggota(
            $pengajuan->anggota,
            'limit_ditolak',
            $this->pesanDitolak($pengajuan, $catatan)
        );
    }

    public function approveKetua(PengajuanLimit $pengajuan, float $nominal, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'approved_bendahara') {
            throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat disetujui Ketua.');
        }

        if ($nominal <= (float) $pengajuan->limit_saat_ini) {
            throw new RuntimeException('Nominal total limit disetujui harus lebih besar dari limit saat ini (Rp '.number_format($pengajuan->limit_saat_ini, 0, ',', '.').').');
        }

        DB::transaction(function () use ($pengajuan, $nominal, $catatan) {
            $anggotaLocked = Anggota::lockForUpdate()->findOrFail($pengajuan->anggota_id);
            $pengajuanLocked = PengajuanLimit::lockForUpdate()->findOrFail($pengajuan->id);

            if ($pengajuanLocked->status !== 'approved_bendahara') {
                throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat disetujui Ketua.');
            }

            if ($nominal <= (float) $pengajuanLocked->limit_saat_ini) {
                throw new RuntimeException('Nominal total limit disetujui harus lebih besar dari limit saat ini (Rp '.number_format($pengajuanLocked->limit_saat_ini, 0, ',', '.').').');
            }

            $limitLama = $anggotaLocked->limit_custom;
            $pengajuanLocked->update([
                'status' => 'disetujui',
                'limit_disetujui' => $nominal,
                'catatan_ketua' => $catatan,
            ]);

            $anggotaLocked->update(['limit_custom' => $nominal]);

            AuditLog::catat(
                'setujui_pengajuan_limit',
                "Limit khusus {$anggotaLocked->nama} disetujui menjadi Rp ".number_format($nominal, 0, ',', '.').' (diminta: '.WaPesan::rupiah($pengajuanLocked->limit_diminta).', bendahara: '.WaPesan::rupiah($pengajuanLocked->limit_disetujui_bendahara).')',
                ['limit_custom' => $limitLama],
                ['limit_custom' => $nominal]
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        WaService::keAnggota(
            $pengajuan->anggota,
            'limit_disetujui',
            $this->pesanDisetujui($pengajuan, $nominal)
        );
    }

    public function rejectKetua(PengajuanLimit $pengajuan, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'approved_bendahara') {
            throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat ditolak Ketua.');
        }

        DB::transaction(function () use ($pengajuan, $catatan) {
            $anggotaLocked = Anggota::lockForUpdate()->findOrFail($pengajuan->anggota_id);
            $pengajuanLocked = PengajuanLimit::lockForUpdate()->findOrFail($pengajuan->id);

            if ($pengajuanLocked->status !== 'approved_bendahara') {
                throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat ditolak Ketua.');
            }

            $pengajuanLocked->update(['status' => 'ditolak', 'catatan_ketua' => $catatan]);

            AuditLog::catat(
                aksi: 'limit_ditolak',
                keterangan: "Pengajuan kenaikan limit untuk {$anggotaLocked->nama} ({$anggotaLocked->no_karyawan}) ditolak Ketua. Diminta: ".WaPesan::rupiah($pengajuanLocked->limit_diminta).', bendahara: '.WaPesan::rupiah($pengajuanLocked->limit_disetujui_bendahara),
                dataLama: ['status' => 'approved_bendahara'],
                dataBaru: ['status' => 'ditolak', 'catatan_ketua' => $catatan]
            );
        });

        $pengajuan->refresh()->loadMissing('anggota');

        WaService::keAnggota(
            $pengajuan->anggota,
            'limit_ditolak',
            $this->pesanDitolak($pengajuan, $catatan)
        );
    }

    private function pesanDisetujui(PengajuanLimit $pengajuan, float $nominal): string
    {
        $isi = "Pengajuan kenaikan limit pinjaman Bapak/Ibu telah *DISETUJUI* oleh Pengurus Koperasi dengan rincian berikut:\n\n"
            .WaPesan::rincian([
                'Limit Sebelumnya' => WaPesan::rupiah($pengajuan->limit_saat_ini),
                'Limit Berlaku Saat Ini' => '*'.WaPesan::rupiah($nominal).'*',
            ])
            ."\n\nLimit baru telah aktif dan dapat digunakan untuk pengajuan pinjaman berikutnya.";

        return WaPesan::susun(
            $pengajuan->anggota->nama,
            $pengajuan->anggota->no_karyawan,
            $isi,
            perihal: 'PERSETUJUAN KENAIKAN LIMIT PINJAMAN',
        );
    }

    private function pesanDitolak(PengajuanLimit $pengajuan, string $catatan): string
    {
        $isi = "Pengajuan kenaikan limit pinjaman Bapak/Ibu *TIDAK DISETUJUI* oleh Pengurus Koperasi.\n\n"
            .WaPesan::rincian([
                'Limit Saat Ini' => WaPesan::rupiah($pengajuan->limit_saat_ini),
                'Limit Diajukan' => WaPesan::rupiah($pengajuan->limit_diminta),
                'Catatan' => $catatan ?: null,
            ])
            ."\n\nUntuk informasi lebih lanjut, silakan menghubungi Pengurus Koperasi.";

        return WaPesan::susun(
            $pengajuan->anggota->nama,
            $pengajuan->anggota->no_karyawan,
            $isi,
            perihal: 'HASIL PENGAJUAN KENAIKAN LIMIT PINJAMAN',
        );
    }

    // ponytail: alias lama agar route/test lama tetap jalan selama transisi
    public function setujui(PengajuanLimit $pengajuan, string $catatan, ?float $nominal = null): void
    {
        $this->approveKetua($pengajuan, $nominal ?? (float) $pengajuan->limit_disetujui_bendahara, $catatan);
    }

    public function tolak(PengajuanLimit $pengajuan, string $catatan): void
    {
        $this->rejectKetua($pengajuan, $catatan);
    }
}
