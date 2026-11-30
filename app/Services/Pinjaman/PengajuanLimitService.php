<?php

namespace App\Services\Pinjaman;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\PengajuanLimit;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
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
        $cek = $this->eligibilitas->cekEligibilitasTambahLimit($anggota);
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

        $mandiriBendahara = $anggota->user?->hasRole('bendahara') && ! $anggota->user->hasRole('ketua_koperasi');
        $statusAwal = $mandiriBendahara ? 'approved_bendahara' : 'diajukan';

        $pengajuan = PengajuanLimit::create([
            'anggota_id' => $anggota->id,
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
            keterangan: "Pengajuan kenaikan limit untuk {$anggota->nama} ({$anggota->no_karyawan}) diajukan. Limit saat ini: ".WaPesan::rupiah($limitSaatIni).', diminta: '.WaPesan::rupiah($limitDiminta)
                .($mandiriBendahara ? ' (pengajuan mandiri Bendahara: langsung ke Ketua).' : ''),
            dataLama: null,
            dataBaru: [
                'pengajuan_id' => $pengajuan->id,
                'anggota_id' => $anggota->id,
                'limit_saat_ini' => $limitSaatIni,
                'limit_diminta' => $limitDiminta,
                'keterangan' => $keterangan,
                'status' => $statusAwal,
            ]
        );

        WaService::keAnggota(
            $anggota,
            'limit_diajukan',
            WaPesan::susun(
                $anggota->nama,
                $anggota->no_karyawan,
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
                    'Pemohon' => $anggota->nama,
                    'No. Karyawan' => $anggota->no_karyawan,
                    'Limit Saat Ini' => WaPesan::rupiah($limitSaatIni),
                    'Limit Diajukan' => WaPesan::rupiah($limitDiminta),
                    'Keterangan' => $keterangan,
                ])
                ."\n\nMohon melakukan verifikasi melalui Sistem Informasi Koperasi Karyawan.",
                perihal: 'VERIFIKASI PENGAJUAN KENAIKAN LIMIT',
                jabatan: $jabatan,
            ),
            roles: $mandiriBendahara ? 'ketua_koperasi' : 'bendahara',
            kecualiUserId: $anggota->user_id,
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

        $pengajuan->loadMissing('anggota.user');
        $mandiriKetua = $pengajuan->anggota?->user?->hasRole('ketua_koperasi') ?? false;

        if ($mandiriKetua) {
            $limitLama = $pengajuan->anggota->limit_custom;
            $catatanKetua = 'Disetujui tanpa self-approval Ketua (diverifikasi Bendahara)';
            $pengajuan->update([
                'status' => 'disetujui',
                'limit_disetujui_bendahara' => $nominal,
                'limit_disetujui' => $nominal,
                'catatan_bendahara' => $catatan,
                'catatan_ketua' => $catatanKetua,
            ]);

            $pengajuan->anggota->update(['limit_custom' => $nominal]);

            AuditLog::catat(
                'setujui_pengajuan_limit',
                "Limit khusus Ketua ({$pengajuan->anggota->nama}) disetujui langsung melalui verifikasi Bendahara menjadi Rp ".number_format($nominal, 0, ',', '.'),
                ['limit_custom' => $limitLama, 'status' => 'diajukan'],
                ['limit_custom' => $nominal, 'status' => 'disetujui', 'catatan_bendahara' => $catatan]
            );

            WaService::keAnggota(
                $pengajuan->anggota,
                'limit_disetujui',
                $this->pesanDisetujui($pengajuan, $nominal)
            );

            return;
        }

        $pengajuan->update([
            'status' => 'approved_bendahara',
            'limit_disetujui_bendahara' => $nominal,
            'catatan_bendahara' => $catatan,
        ]);

        AuditLog::catat(
            'limit_setujui_bendahara',
            "Pengajuan limit #{$pengajuan->id} ({$pengajuan->anggota->nama}) disetujui Bendahara sebesar ".WaPesan::rupiah($nominal).' dari diminta '.WaPesan::rupiah($pengajuan->limit_diminta),
            ['status' => 'diajukan'],
            ['status' => 'approved_bendahara', 'limit_disetujui_bendahara' => $nominal, 'catatan_bendahara' => $catatan]
        );
    }

    public function rejectBendahara(PengajuanLimit $pengajuan, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak Bendahara.');
        }

        $pengajuan->update(['status' => 'ditolak', 'catatan_bendahara' => $catatan]);

        AuditLog::catat(
            aksi: 'limit_tolak_bendahara',
            keterangan: "Pengajuan kenaikan limit untuk {$pengajuan->anggota->nama} ({$pengajuan->anggota->no_karyawan}) ditolak Bendahara. Diminta: ".WaPesan::rupiah($pengajuan->limit_diminta),
            dataLama: ['status' => 'diajukan'],
            dataBaru: ['status' => 'ditolak', 'catatan_bendahara' => $catatan]
        );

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

        $limitLama = $pengajuan->anggota->limit_custom;
        $pengajuan->update([
            'status' => 'disetujui',
            'limit_disetujui' => $nominal,
            'catatan_ketua' => $catatan,
        ]);

        $pengajuan->anggota->update(['limit_custom' => $nominal]);

        AuditLog::catat(
            'setujui_pengajuan_limit',
            "Limit khusus {$pengajuan->anggota->nama} disetujui menjadi Rp ".number_format($nominal, 0, ',', '.').' (diminta: '.WaPesan::rupiah($pengajuan->limit_diminta).', bendahara: '.WaPesan::rupiah($pengajuan->limit_disetujui_bendahara).')',
            ['limit_custom' => $limitLama],
            ['limit_custom' => $nominal]
        );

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

        $pengajuan->update(['status' => 'ditolak', 'catatan_ketua' => $catatan]);

        AuditLog::catat(
            aksi: 'limit_ditolak',
            keterangan: "Pengajuan kenaikan limit untuk {$pengajuan->anggota->nama} ({$pengajuan->anggota->no_karyawan}) ditolak Ketua. Diminta: ".WaPesan::rupiah($pengajuan->limit_diminta).', bendahara: '.WaPesan::rupiah($pengajuan->limit_disetujui_bendahara),
            dataLama: ['status' => 'approved_bendahara'],
            dataBaru: ['status' => 'ditolak', 'catatan_ketua' => $catatan]
        );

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
