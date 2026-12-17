<?php

namespace App\Services\Pinjaman;

use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\AuditLog;
use App\Models\PengajuanPercepatan;
use App\Models\Pinjaman;
use App\Models\User;
use App\Services\Wa\WaPesan;
use App\Services\Wa\WaService;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PercepatanPinjamanService
{
    public function __construct(private EligibilitasPinjamanService $eligibilitas) {}

    private function tolakBilaSelfApproval(PengajuanPercepatan $pengajuan, ?int $aktorId = null): void
    {
        $aktorId ??= auth()->id();
        $pengajuan->loadMissing('pinjaman.anggota');
        if ($aktorId !== null && $pengajuan->pinjaman?->anggota?->user_id !== null && (int) $pengajuan->pinjaman->anggota->user_id === (int) $aktorId) {
            throw new RuntimeException('Anda tidak dapat memproses pengajuan perubahan tenor milik sendiri.');
        }
    }

    public function ajukan(Pinjaman $pinjaman, string $tipe, ?int $tenorBaru, string $keterangan): PengajuanPercepatan
    {
        $pinjaman->loadMissing('anggota.user');

        [$pengajuan, $pinjamanSegar, $mandiriBendahara] = DB::transaction(function () use ($pinjaman, $tipe, $tenorBaru, $keterangan) {
            $anggotaLocked = Anggota::lockForUpdate()->findOrFail($pinjaman->anggota_id);
            $pinjamanLocked = Pinjaman::with('anggota.user')->lockForUpdate()->findOrFail($pinjaman->id);

            if ($anggotaLocked->status !== 'aktif') {
                throw new RuntimeException('Hanya anggota berstatus aktif yang dapat mengajukan perubahan tenor atau pelunasan dipercepat.');
            }

            $adaPinjamanBerjalan = $anggotaLocked->pinjaman()
                ->whereIn('status', ['diajukan', 'approved_admin', 'approved_bendahara'])
                ->exists();

            if ($adaPinjamanBerjalan) {
                throw new RuntimeException('Pengajuan pinjaman sedang diproses.');
            }

            if ($pinjamanLocked->status !== 'aktif') {
                throw new RuntimeException('Hanya pinjaman aktif yang bisa diajukan perubahan.');
            }
            if ($pinjamanLocked->sudah_pakai_percepatan) {
                throw new RuntimeException('Pinjaman ini sudah pernah menggunakan hak perubahan tenor/pelunasan dipercepat.');
            }

            $adaPengajuanMenunggu = PengajuanPercepatan::where('pinjaman_id', $pinjamanLocked->id)
                ->whereIn('status', ['diajukan', 'approved_bendahara'])
                ->exists();
            if ($adaPengajuanMenunggu) {
                throw new RuntimeException('Sudah ada pengajuan yang masih diproses untuk pinjaman ini.');
            }

            if ($tipe === 'perpanjang') {
                $tenorMaksimal = $this->eligibilitas->tenorMaksimal((float) $pinjamanLocked->nominal);
                if (! $tenorMaksimal || $tenorBaru > $tenorMaksimal) {
                    throw new RuntimeException("Tenor maksimal untuk nominal pinjaman ini adalah {$tenorMaksimal} bulan.");
                }
            }

            $mandiriBendahara = $pinjamanLocked->anggota?->user?->hasRole('bendahara')
                && ! $pinjamanLocked->anggota->user->hasRole('ketua_koperasi');
            $statusAwal = $mandiriBendahara ? 'approved_bendahara' : 'diajukan';

            $pengajuan = PengajuanPercepatan::create([
                'pinjaman_id' => $pinjamanLocked->id,
                'tipe' => $tipe,
                'tenor_lama' => $pinjamanLocked->tenor_bulan,
                'tenor_baru' => in_array($tipe, ['percepat', 'perpanjang']) ? $tenorBaru : null,
                'keterangan' => $keterangan,
                'status' => $statusAwal,
                'catatan_bendahara' => $mandiriBendahara ? 'Diajukan mandiri oleh Bendahara' : null,
                'tanggal_pengajuan' => now(),
            ]);

            AuditLog::catat(
                aksi: 'percepatan_diajukan',
                keterangan: 'Pengajuan perubahan tenor '.self::labelTipe($tipe)." untuk pinjaman #{$pinjamanLocked->id} ({$anggotaLocked->nama}) diajukan. Nominal pinjaman: ".WaPesan::rupiah($pinjamanLocked->nominal)
                    .($mandiriBendahara ? ' (pengajuan mandiri Bendahara: langsung ke Ketua).' : ''),
                dataLama: null,
                dataBaru: [
                    'pengajuan_id' => $pengajuan->id,
                    'pinjaman_id' => $pinjamanLocked->id,
                    'tipe' => $tipe,
                    'tenor_lama' => $pinjamanLocked->tenor_bulan,
                    'tenor_baru' => $tenorBaru,
                    'keterangan' => $keterangan,
                    'status' => $statusAwal,
                ]
            );

            return [$pengajuan, $pinjamanLocked, $mandiriBendahara];
        });

        $pinjaman = $pinjamanSegar;

        $labelTipe = self::labelTipe($tipe);
        $perubahanTenor = $pengajuan->tenor_baru
            ? "{$pengajuan->tenor_lama} bulan menjadi *{$pengajuan->tenor_baru} bulan*"
            : null;

        WaService::keAnggota(
            $pinjaman->anggota,
            'perubahan_tenor_diajukan',
            WaPesan::susun(
                $pinjaman->anggota->nama,
                $pinjaman->anggota->no_karyawan,
                'Pengajuan perubahan jadwal angsuran Bapak/Ibu telah kami terima pada '.WaPesan::tanggal(now())." dengan rincian berikut:\n\n"
                .WaPesan::rincian([
                    'Nomor Referensi Pinjaman' => "#{$pinjaman->id}",
                    'Jenis Pengajuan' => $labelTipe,
                    'Perubahan Tenor' => $perubahanTenor,
                    'Keterangan' => $keterangan,
                ])
                ."\n\nStatus : *Dalam Proses Verifikasi Pengurus Koperasi*\n\n"
                .'Pemberitahuan hasil pengajuan akan disampaikan melalui WhatsApp ini.',
                perihal: 'PENERIMAAN PENGAJUAN PERUBAHAN JADWAL ANGSURAN',
            )
        );

        WaService::kePengurus(
            'perubahan_tenor_diajukan',
            fn (User $user, string $jabatan) => WaPesan::susun(
                $user->anggota->nama,
                null,
                "Terdapat pengajuan perubahan jadwal angsuran yang memerlukan verifikasi dengan rincian berikut:\n\n"
                .WaPesan::rincian([
                    'Pemohon' => $pinjaman->anggota->nama,
                    'No. Karyawan' => $pinjaman->anggota->no_karyawan,
                    'Nomor Referensi Pinjaman' => "#{$pinjaman->id}",
                    'Nominal Pinjaman' => WaPesan::rupiah($pinjaman->nominal),
                    'Jenis Pengajuan' => $labelTipe,
                    'Perubahan Tenor' => $pengajuan->tenor_baru ? "{$pengajuan->tenor_lama} bulan menjadi {$pengajuan->tenor_baru} bulan" : null,
                    'Keterangan' => $keterangan,
                ])
                ."\n\nMohon melakukan verifikasi melalui Sistem Informasi Koperasi Karyawan.",
                perihal: 'VERIFIKASI PERUBAHAN JADWAL ANGSURAN',
                jabatan: $jabatan,
            ),
            roles: $mandiriBendahara ? 'ketua_koperasi' : 'bendahara',
            kecualiUserId: $pinjaman->anggota?->user_id,
        );

        return $pengajuan;
    }

    /**
     * Preview simulasi jadwal/nominal SEBELUM disubmit, dipakai di form pengajuan.
     */
    public function preview(Pinjaman $pinjaman, string $tipe, ?int $tenorBaru): array
    {
        $attrs = $pinjaman->getAttributes();
        if (array_key_exists('angsuran_belum_bayar_sum_nominal_pokok', $attrs)) {
            $sisaPokok = (float) ($attrs['angsuran_belum_bayar_sum_nominal_pokok'] ?? 0);
        } elseif ($pinjaman->relationLoaded('angsuranBelumBayar')) {
            $sisaPokok = (float) $pinjaman->getRelation('angsuranBelumBayar')->sum('nominal_pokok');
        } elseif ($pinjaman->relationLoaded('angsuran')) {
            $sisaPokok = (float) $pinjaman->getRelation('angsuran')->where('status', 'belum_bayar')->sum('nominal_pokok');
        } else {
            $sisaPokok = (float) $pinjaman->angsuranBelumBayar()->sum('nominal_pokok');
        }
        $persentase = (float) $pinjaman->persentase_bunga / 100;

        if ($tipe === 'lunas_total') {
            $bunga = round($sisaPokok * $persentase, 2);

            return [
                'sisa_pokok' => $sisaPokok,
                'bunga' => $bunga,
                'total_bayar' => $sisaPokok + $bunga,
            ];
        }

        $pokokPerBulan = round($sisaPokok / $tenorBaru, 2);
        $sisa = $sisaPokok;
        $jadwal = [];

        for ($i = 1; $i <= $tenorBaru; $i++) {
            $bunga = round($sisa * $persentase, 2);
            $jadwal[] = [
                'cicilan_ke' => $i,
                'nominal_pokok' => $pokokPerBulan,
                'nominal_bunga' => $bunga,
                'total_bayar' => $pokokPerBulan + $bunga,
            ];
            $sisa -= $pokokPerBulan;
        }

        return ['sisa_pokok' => $sisaPokok, 'jadwal' => $jadwal];
    }

    public function approveBendahara(PengajuanPercepatan $p, string $catatan, ?int $aktorId = null, ?string $bulanBerlaku = null): void
    {
        $this->tolakBilaSelfApproval($p, $aktorId);

        if ($p->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat diverifikasi Bendahara.');
        }

        $p->loadMissing('pinjaman.anggota.user');
        $mandiriKetua = $p->pinjaman?->anggota?->user?->hasRole('ketua_koperasi') ?? false;

        if ($mandiriKetua) {
            $bulanFinal = $bulanBerlaku ?? ($p->tipe === 'lunas_total' ? 'bulan_ini' : 'bulan_depan');
            $this->terapkanJadwalFinal(
                $p,
                'Disetujui tanpa self-approval Ketua (diverifikasi Bendahara)',
                $bulanFinal,
                $catatan,
                'diajukan'
            );

            return;
        }

        $statusLama = $p->status;
        DB::transaction(function () use ($p, $catatan, &$statusLama) {
            $pLocked = PengajuanPercepatan::with('pinjaman')->lockForUpdate()->findOrFail($p->id);
            if ($pLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat diverifikasi Bendahara.');
            }
            $statusLama = $pLocked->status;
            $pLocked->update(['status' => 'approved_bendahara', 'catatan_bendahara' => $catatan]);

            AuditLog::catat(
                aksi: 'percepatan_setujui_bendahara',
                keterangan: "Pengajuan percepatan #{$pLocked->id} (pinjaman #{$pLocked->pinjaman->id}) disetujui oleh Bendahara. Jenis: ".self::labelTipe($pLocked->tipe),
                dataLama: ['status' => $statusLama],
                dataBaru: ['status' => 'approved_bendahara', 'catatan_bendahara' => $catatan]
            );
        });

        $p->refresh();
    }

    public function rejectBendahara(PengajuanPercepatan $p, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($p, $aktorId);

        if ($p->status !== 'diajukan') {
            throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak Bendahara.');
        }

        DB::transaction(function () use ($p, $catatan) {
            $pLocked = PengajuanPercepatan::with('pinjaman.anggota')->lockForUpdate()->findOrFail($p->id);
            if ($pLocked->status !== 'diajukan') {
                throw new RuntimeException('Hanya pengajuan berstatus Diajukan yang dapat ditolak Bendahara.');
            }
            $statusLama = $pLocked->status;
            $pLocked->update(['status' => 'ditolak', 'catatan_bendahara' => $catatan]);

            AuditLog::catat(
                aksi: 'percepatan_tolak_bendahara',
                keterangan: "Pengajuan percepatan #{$pLocked->id} (pinjaman #{$pLocked->pinjaman->id}) ditolak oleh Bendahara. Jenis: ".self::labelTipe($pLocked->tipe),
                dataLama: ['status' => $statusLama],
                dataBaru: ['status' => 'ditolak', 'catatan_bendahara' => $catatan]
            );
        });

        $p->refresh()->loadMissing('pinjaman.anggota');

        WaService::keAnggota(
            $p->pinjaman->anggota,
            'perubahan_tenor_ditolak',
            self::pesanDitolak('Bendahara', $p, $catatan)
        );
    }

    public function rejectKetua(PengajuanPercepatan $p, string $catatan, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($p, $aktorId);

        if ($p->status !== 'approved_bendahara') {
            throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat ditolak Ketua.');
        }

        DB::transaction(function () use ($p, $catatan) {
            $pLocked = PengajuanPercepatan::with('pinjaman.anggota')->lockForUpdate()->findOrFail($p->id);
            if ($pLocked->status !== 'approved_bendahara') {
                throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat ditolak Ketua.');
            }
            $statusLama = $pLocked->status;
            $pLocked->update(['status' => 'ditolak', 'catatan_ketua' => $catatan]);

            AuditLog::catat(
                aksi: 'percepatan_tolak_ketua',
                keterangan: "Pengajuan percepatan #{$pLocked->id} (pinjaman #{$pLocked->pinjaman->id}) ditolak oleh Ketua. Jenis: ".self::labelTipe($pLocked->tipe),
                dataLama: ['status' => $statusLama],
                dataBaru: ['status' => 'ditolak', 'catatan_ketua' => $catatan]
            );
        });

        $p->refresh()->loadMissing('pinjaman.anggota');

        WaService::keAnggota(
            $p->pinjaman->anggota,
            'perubahan_tenor_ditolak',
            self::pesanDitolak('Ketua', $p, $catatan)
        );
    }

    public function approveKetua(PengajuanPercepatan $pengajuan, string $catatan, string $bulanBerlaku, ?int $aktorId = null): void
    {
        $this->tolakBilaSelfApproval($pengajuan, $aktorId);

        if ($pengajuan->status !== 'approved_bendahara') {
            throw new RuntimeException('Hanya pengajuan berstatus Disetujui Bendahara yang dapat disetujui Ketua.');
        }

        $this->terapkanJadwalFinal($pengajuan, $catatan, $bulanBerlaku, null, 'approved_bendahara');
    }

    private function terapkanJadwalFinal(
        PengajuanPercepatan $pengajuan,
        string $catatanKetua,
        string $bulanBerlaku,
        ?string $catatanBendaharaOverride = null,
        string $expectedStatus = 'approved_bendahara',
    ): void {
        DB::transaction(function () use ($pengajuan, $catatanKetua, $bulanBerlaku, $catatanBendaharaOverride, $expectedStatus) {
            // Urutan lock kanonik: Anggota -> Angsuran -> Pinjaman -> PengajuanPercepatan (anti AB-BA deadlock).
            $anggotaId = Pinjaman::where('id', $pengajuan->pinjaman_id)->value('anggota_id');
            if ($anggotaId) {
                Anggota::lockForUpdate()->find($anggotaId);
            }

            $semuaBelumBayar = Angsuran::where('pinjaman_id', $pengajuan->pinjaman_id)
                ->where('status', 'belum_bayar')
                ->orderBy('cicilan_ke')
                ->lockForUpdate()
                ->get();

            $pinjaman = Pinjaman::lockForUpdate()->findOrFail($pengajuan->pinjaman_id);
            $pengajuanLocked = PengajuanPercepatan::lockForUpdate()->findOrFail($pengajuan->id);

            if ($pengajuanLocked->status !== $expectedStatus) {
                throw new RuntimeException('Status pengajuan perubahan tenor sudah berubah. Muat ulang halaman.');
            }
            $statusLama = $pengajuanLocked->status;

            if ($pinjaman->status !== 'aktif') {
                throw new RuntimeException('Hanya pinjaman aktif yang dapat menerapkan perubahan jadwal.');
            }
            if ($pinjaman->sudah_pakai_percepatan) {
                throw new RuntimeException('Pinjaman ini sudah pernah menggunakan hak perubahan tenor/pelunasan dipercepat.');
            }

            // Lunas Total SELALU ganti semua sisa cicilan (tidak ada pengecualian bulan berjalan)
            if ($pengajuanLocked->tipe === 'lunas_total') {
                $angsuranDigantikan = $semuaBelumBayar;
            } elseif ($bulanBerlaku === 'bulan_depan') {
                $akhirBulanIni = now()->endOfMonth()->toDateString();
                $cicilanBulanIni = $semuaBelumBayar->first(
                    fn ($a) => $a->tanggal_jatuh_tempo->toDateString() === $akhirBulanIni
                );
                $angsuranDigantikan = $cicilanBulanIni
                    ? $semuaBelumBayar->reject(fn ($a) => $a->id === $cicilanBulanIni->id)
                    : $semuaBelumBayar;
            } else {
                $angsuranDigantikan = $semuaBelumBayar;
            }

            $sisaPokok = (float) $angsuranDigantikan->sum('nominal_pokok');
            if ($angsuranDigantikan->isEmpty() || $sisaPokok <= 0) {
                throw new RuntimeException('Tidak ada sisa cicilan pokok yang dapat diubah jadwalnya.');
            }

            if ($angsuranDigantikan->isNotEmpty()) {
                Angsuran::whereIn('id', $angsuranDigantikan->pluck('id'))
                    ->update(['status' => 'digantikan', 'pengajuan_percepatan_id' => $pengajuanLocked->id]);
            }

            $payload = [
                'status' => 'aktif',
                'catatan_ketua' => $catatanKetua,
                'bulan_berlaku' => $bulanBerlaku,
                'sisa_pokok_saat_approval' => $sisaPokok,
            ];
            if ($catatanBendaharaOverride !== null) {
                $payload['catatan_bendahara'] = $catatanBendaharaOverride;
            }
            $pengajuanLocked->update($payload);

            $tanggalMulai = $bulanBerlaku === 'bulan_ini' ? now() : now()->addMonthNoOverflow();
            $persentase = (float) $pinjaman->persentase_bunga / 100;

            if ($pengajuanLocked->tipe === 'lunas_total') {
                $bunga = round($sisaPokok * $persentase, 2);
                $totalBayar = $sisaPokok + $bunga;

                $pengajuanLocked->update(['nominal_final' => $totalBayar]);

                $pengajuanLocked->angsuranBaru()->create([
                    'cicilan_ke' => 1,
                    'nominal_pokok' => $sisaPokok,
                    'nominal_bunga' => $bunga,
                    'total_bayar' => $totalBayar,
                    'status' => 'belum_bayar',
                    'tanggal_jatuh_tempo' => $tanggalMulai->copy()->endOfMonth(),
                ]);
            } else {
                $tenorBaru = $pengajuanLocked->tenor_baru;
                $pokokPerBulan = round($sisaPokok / $tenorBaru, 2);
                $sisa = $sisaPokok;

                for ($i = 1; $i <= $tenorBaru; $i++) {
                    $bunga = round($sisa * $persentase, 2);

                    // Cicilan terakhir menyerap sisa pembulatan supaya Σpokok == sisa pokok persis
                    $pokok = ($i === $tenorBaru) ? $sisa : $pokokPerBulan;

                    $pengajuanLocked->angsuranBaru()->create([
                        'cicilan_ke' => $i,
                        'nominal_pokok' => $pokok,
                        'nominal_bunga' => $bunga,
                        'total_bayar' => $pokok + $bunga,
                        'status' => 'belum_bayar',
                        'tanggal_jatuh_tempo' => $tanggalMulai->copy()->addMonths($i - 1)->endOfMonth(),
                    ]);

                    $sisa -= $pokok;
                }
            }

            $pinjaman->update(['sudah_pakai_percepatan' => true]);

            AuditLog::catat(
                aksi: 'percepatan_setujui_ketua',
                keterangan: "Pengajuan percepatan #{$pengajuanLocked->id} (pinjaman #{$pinjaman->id}) disetujui. Jenis: ".self::labelTipe($pengajuanLocked->tipe).", berlaku: {$bulanBerlaku}",
                dataLama: ['status' => $statusLama],
                dataBaru: [
                    'status' => 'aktif',
                    'catatan_ketua' => $catatanKetua,
                    'bulan_berlaku' => $bulanBerlaku,
                    'sisa_pokok_saat_approval' => $pengajuanLocked->sisa_pokok_saat_approval,
                    'nominal_final' => $pengajuanLocked->nominal_final,
                ]
            );
        });

        $pengajuan->refresh()->loadMissing('pinjaman.anggota');

        $mulaiBerlaku = $bulanBerlaku === 'bulan_ini'
            ? WaPesan::bulanTahun(now())
            : WaPesan::bulanTahun(now()->addMonthNoOverflow());

        $catatanAnggota = ($catatanKetua && ! str_starts_with($catatanKetua, 'Disetujui tanpa self-approval'))
            ? $catatanKetua
            : null;

        $isi = "Pengajuan perubahan jadwal angsuran Bapak/Ibu telah *DISETUJUI* oleh Pengurus Koperasi dengan rincian berikut:\n\n"
            .WaPesan::rincian([
                'Nomor Referensi Pinjaman' => "#{$pengajuan->pinjaman->id}",
                'Jenis Pengajuan' => self::labelTipe($pengajuan->tipe),
                'Tenor Baru' => $pengajuan->tenor_baru ? "{$pengajuan->tenor_baru} bulan" : null,
                'Mulai Berlaku' => "*{$mulaiBerlaku}*",
                'Catatan' => $catatanAnggota,
            ])
            ."\n\nJadwal angsuran terbaru dapat dilihat melalui Portal Anggota.";

        WaService::keAnggota(
            $pengajuan->pinjaman->anggota,
            'perubahan_tenor_disetujui_ketua',
            WaPesan::susun(
                $pengajuan->pinjaman->anggota->nama,
                $pengajuan->pinjaman->anggota->no_karyawan,
                $isi,
                perihal: 'PERSETUJUAN PERUBAHAN JADWAL ANGSURAN',
            )
        );
    }

    private static function labelTipe(string $tipe): string
    {
        return match ($tipe) {
            'percepat' => 'Percepatan Pelunasan',
            'perpanjang' => 'Perpanjangan Tenor',
            'lunas_total' => 'Pelunasan Total',
            default => ucfirst($tipe),
        };
    }

    private static function pesanDitolak(string $oleh, PengajuanPercepatan $p, string $catatan): string
    {
        $isi = "Pengajuan perubahan jadwal angsuran Bapak/Ibu *TIDAK DISETUJUI* oleh Pengurus Koperasi.\n\n"
            .WaPesan::rincian([
                'Nomor Referensi Pinjaman' => "#{$p->pinjaman->id}",
                'Jenis Pengajuan' => self::labelTipe($p->tipe),
                'Catatan' => $catatan ?: null,
            ])
            ."\n\nUntuk informasi lebih lanjut, silakan menghubungi Pengurus Koperasi.";

        return WaPesan::susun(
            $p->pinjaman->anggota->nama,
            $p->pinjaman->anggota->no_karyawan,
            $isi,
            perihal: 'HASIL PENGAJUAN PERUBAHAN JADWAL ANGSURAN',
        );
    }
}
