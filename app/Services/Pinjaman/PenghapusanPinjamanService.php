<?php

namespace App\Services\Pinjaman;

use App\Models\Anggota;
use App\Models\Angsuran;
use App\Models\AngsuranPercepatan;
use App\Models\AuditLog;
use App\Models\PengajuanPenghapusanPinjaman;
use App\Models\Pinjaman;
use App\Models\User;
use App\Services\Dokumen\PenomoranDokumenService;
use App\Services\Wa\WaPesan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PenghapusanPinjamanService
{
    /**
     * Hitung rincian pokok & bunga terbayar serta sisa pokok & bunga belum terbayar
     * dari jadwal aktif pinjaman (selaras dengan perhitungan Piutang Neraca).
     */
    public function hitungRincianPinjaman(Pinjaman $pinjaman): array
    {
        $jadwal = $pinjaman->jadwalAktif();
        $lunas = $jadwal->where('status', 'lunas');
        $belum = $jadwal->where('status', 'belum_bayar')->sortBy('cicilan_ke')->values();

        $nominalPinjaman = round((float) $pinjaman->nominal, 2);
        $totalPokokTerbayar = round((float) $lunas->sum('nominal_pokok'), 2);
        $totalBungaTerbayar = round((float) $lunas->sum('nominal_bunga'), 2);

        $sisaCicilan = $belum->count();
        $sisaPokok = round(max(0.0, $nominalPinjaman - $totalPokokTerbayar), 2);
        $sisaBunga = round((float) $belum->sum('nominal_bunga'), 2);
        $sisaTotalTagihan = round($sisaPokok + $sisaBunga, 2);

        $hariIni = now()->startOfDay();
        $terlambat = $belum->filter(fn ($a) => $a->tanggal_jatuh_tempo && $a->tanggal_jatuh_tempo->lt($hariIni));
        $jatuhTempoTertua = $belum->first()?->tanggal_jatuh_tempo;

        return [
            'nominal_pinjaman' => $nominalPinjaman,
            'total_pokok_terbayar' => $totalPokokTerbayar,
            'total_bunga_terbayar' => $totalBungaTerbayar,
            'sisa_cicilan' => $sisaCicilan,
            'sisa_pokok' => $sisaPokok,
            'sisa_bunga' => $sisaBunga,
            'sisa_total_tagihan' => $sisaTotalTagihan,
            'jumlah_terlambat' => $terlambat->count(),
            'jatuh_tempo_tertua' => $jatuhTempoTertua?->format('d M Y'),
            'jatuh_tempo_tertua_iso' => $jatuhTempoTertua?->format('Y-m-d'),
            'cicilan_awal_belum_bayar' => $belum->first()?->cicilan_ke,
        ];
    }

    /**
     * Daftar pinjaman aktif yang memiliki cicilan belum terbayar dan belum memiliki
     * pengajuan penghapusan aktif (diajukan / dalam proses approval).
     * Bila $aktor diisi, pinjaman milik $aktor sendiri dikecualikan agar tidak self-submit.
     */
    public function daftarPinjamanMenunggak(?User $aktor = null): Collection
    {
        $pinjamanBerpengajuan = PengajuanPenghapusanPinjaman::whereNotIn('status', ['ditolak'])
            ->pluck('pinjaman_id')
            ->all();

        return Pinjaman::with([
            'anggota',
            'angsuran' => fn ($q) => $q->where('status', '!=', 'digantikan')->orderBy('cicilan_ke'),
            'pengajuanPercepatan' => fn ($q) => $q->where('status', 'aktif')->latest()->with('angsuranBaru'),
        ])
            ->where('status', 'aktif')
            ->when(! empty($pinjamanBerpengajuan), fn ($q) => $q->whereNotIn('id', $pinjamanBerpengajuan))
            ->when($aktor, fn ($q) => $q->whereDoesntHave('anggota', fn ($qa) => $qa->where('user_id', $aktor->id)))
            ->orderBy('tanggal_pencairan')
            ->get()
            ->map(function (Pinjaman $p) {
                $rincian = $this->hitungRincianPinjaman($p);
                if ($rincian['sisa_cicilan'] <= 0 || $rincian['sisa_pokok'] <= 0) {
                    return null;
                }

                return [
                    'pinjaman_id' => $p->id,
                    'nomor_dokumen' => $p->nomor_dokumen ?? ('#'.$p->id),
                    'tanggal_cair' => $p->tanggal_pencairan?->format('d M Y') ?? $p->tanggal_pengajuan?->format('d M Y') ?? '-',
                    'tenor_bulan' => $p->tenor_bulan,
                    'anggota' => [
                        'id' => $p->anggota?->id,
                        'nama' => $p->anggota?->nama ?? '-',
                        'no_karyawan' => $p->anggota?->no_karyawan ?? '-',
                        'no_anggota' => $p->anggota?->no_anggota ?? '-',
                        'cabang' => $p->anggota?->cabang ?? '-',
                        'foto_url' => $p->anggota?->foto_url,
                        'status' => $p->anggota?->status ?? '-',
                    ],
                    ...$rincian,
                ];
            })
            ->filter()
            ->sortByDesc('jumlah_terlambat')
            ->values();
    }

    /**
     * Cek apakah user yang login berhak melakukan approval/reject pada pengajuan ini.
     * Dalam mode paralel 3 Pengawas, Pengawas 1, 2, dan 3 dapat memproses secara bersamaan
     * selama belum memberikan persetujuan sebelumnya.
     */
    public function bisaDiprosesOleh(PengajuanPenghapusanPinjaman $pengajuan, User $user): bool
    {
        if (! $pengajuan->isBerjalan()) {
            return false;
        }

        if ($pengajuan->relationLoaded('anggota')) {
            if ($pengajuan->anggota?->user_id && $pengajuan->anggota->user_id === $user->id) {
                return false;
            }
        } else {
            $userAnggotaId = $user->anggota?->id;
            if ($userAnggotaId !== null && (int) $pengajuan->anggota_id === (int) $userAnggotaId) {
                return false;
            }
        }

        if ($user->hasRole('super_admin')) {
            return ! $pengajuan->semuaPengawasSetuju();
        }

        if ($pengajuan->pengaju_user_id === $user->id) {
            return false;
        }

        if (! $user->can('penghapusan-pinjaman.approve-pengawas')) {
            return false;
        }

        $level = $user->levelPengawas();
        if (! in_array($level, [1, 2, 3], true)) {
            return false;
        }

        if ($pengajuan->sudahDisetujuiLevel($level)) {
            return false;
        }

        return ! in_array($user->id, [
            $pengajuan->approved_pengawas_1_by,
            $pengajuan->approved_pengawas_2_by,
            $pengajuan->approved_pengawas_3_by,
        ], true);
    }

    /**
     * Hitung jumlah pengajuan penghapusan pinjaman yang masih menunggu keputusan user ini.
     */
    public function hitungAntreanUntukUser(User $user): int
    {
        $myAnggotaId = $user->anggota?->id;

        if ($user->hasRole('super_admin')) {
            return PengajuanPenghapusanPinjaman::whereIn('status', PengajuanPenghapusanPinjaman::STATUS_BERJALAN)
                ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
                ->count();
        }

        if (! $user->can('penghapusan-pinjaman.approve-pengawas')) {
            return 0;
        }

        $level = $user->levelPengawas();
        if (! in_array($level, [1, 2, 3], true)) {
            return 0;
        }

        $kolomApproved = "approved_pengawas_{$level}_at";

        return PengajuanPenghapusanPinjaman::whereIn('status', PengajuanPenghapusanPinjaman::STATUS_BERJALAN)
            ->whereNull($kolomApproved)
            ->where(fn ($q) => $q->whereNull('pengaju_user_id')->orWhere('pengaju_user_id', '!=', $user->id))
            ->when($myAnggotaId, fn ($q) => $q->where('anggota_id', '!=', $myAnggotaId))
            ->count();
    }

    /**
     * Ketua Koperasi atau Super Admin mengajukan penghapusan pinjaman menunggak.
     * Pengajuan langsung terbuka paralel untuk Pengawas 1, Pengawas 2, dan Pengawas 3.
     */
    public function ajukan(Pinjaman $pinjaman, string $alasan, User $aktor): PengajuanPenghapusanPinjaman
    {
        if (! $aktor->hasRole('super_admin') && ! $aktor->can('penghapusan-pinjaman.ajukan')) {
            throw new RuntimeException('Pengajuan penghapusan pinjaman hanya dapat dilakukan oleh Ketua Koperasi atau Super Admin.');
        }

        $alasan = trim($alasan);

        return DB::transaction(function () use ($pinjaman, $alasan, $aktor) {
            $pinjamanLocked = Pinjaman::with('anggota.user')->lockForUpdate()->findOrFail($pinjaman->id);

            if ($pinjamanLocked->status !== 'aktif') {
                throw new RuntimeException('Hanya pinjaman berstatus Aktif yang dapat diajukan penghapusan.');
            }

            if ($pinjamanLocked->anggota?->user_id && $pinjamanLocked->anggota->user_id === $aktor->id) {
                throw new RuntimeException('Anda tidak dapat mengajukan penghapusan untuk pinjaman Anda sendiri.');
            }

            $sudahAda = PengajuanPenghapusanPinjaman::where('pinjaman_id', $pinjamanLocked->id)
                ->whereNotIn('status', ['ditolak'])
                ->lockForUpdate()
                ->exists();

            if ($sudahAda) {
                throw new RuntimeException('Pinjaman ini sudah memiliki pengajuan penghapusan yang sedang diproses atau telah disetujui.');
            }

            $pinjamanLocked->refresh();
            $rincian = $this->hitungRincianPinjaman($pinjamanLocked);

            if ($rincian['sisa_cicilan'] <= 0 || $rincian['sisa_pokok'] <= 0) {
                throw new RuntimeException('Pinjaman ini tidak memiliki sisa pokok angsuran yang belum dibayar.');
            }

            // Bila pinjaman menunggak dimiliki salah satu Pengawas, slot Pengawas ybs dilewati otomatis agar tak self-approve.
            $ownerLevel = $pinjamanLocked->anggota?->user?->levelPengawas();

            $payload = [
                'pinjaman_id' => $pinjamanLocked->id,
                'anggota_id' => $pinjamanLocked->anggota_id,
                'pengaju_user_id' => $aktor->id,
                'tanggal_pengajuan' => now()->toDateString(),
                'alasan' => $alasan,
                'nominal_pinjaman' => $rincian['nominal_pinjaman'],
                'total_pokok_terbayar' => $rincian['total_pokok_terbayar'],
                'total_bunga_terbayar' => $rincian['total_bunga_terbayar'],
                'sisa_cicilan' => $rincian['sisa_cicilan'],
                'sisa_pokok' => $rincian['sisa_pokok'],
                'sisa_bunga' => $rincian['sisa_bunga'],
                'sisa_total_tagihan' => $rincian['sisa_total_tagihan'],
                'status' => 'diajukan',
            ];

            if (in_array($ownerLevel, [1, 2, 3], true)) {
                $payload["approved_pengawas_{$ownerLevel}_at"] = now();
                $payload["catatan_pengawas_{$ownerLevel}"] = "Dilewati otomatis (pinjaman milik Pengawas {$ownerLevel})";
            }

            $pengajuan = PengajuanPenghapusanPinjaman::create($payload);

            AuditLog::catat(
                aksi: 'penghapusan_pinjaman_diajukan',
                keterangan: "Pengajuan penghapusan pinjaman #{$pinjamanLocked->id} ({$pinjamanLocked->anggota->nama}) diajukan oleh {$aktor->name} dan dikirim ke seluruh Pengawas (1, 2, dan 3). "
                    .'Sisa pokok dihapusbukukan: '.WaPesan::rupiah($rincian['sisa_pokok'])
                    ." ({$rincian['sisa_cicilan']}x sisa cicilan). Alasan: {$alasan}",
                dataLama: ['pinjaman_status' => $pinjamanLocked->status],
                dataBaru: [
                    'pengajuan_id' => $pengajuan->id,
                    'pinjaman_id' => $pinjamanLocked->id,
                    'anggota_id' => $pinjamanLocked->anggota_id,
                    'sisa_pokok' => $rincian['sisa_pokok'],
                    'sisa_bunga' => $rincian['sisa_bunga'],
                    'status' => 'diajukan',
                ],
                userId: $aktor->id,
            );

            return $pengajuan;
        });
    }

    /**
     * Proses persetujuan paralel oleh Badan Pengawas (Pengawas 1, 2, dan 3).
     * Ketiga Pengawas dapat menyetujui dalam urutan apa pun.
     * Penghapusan pinjaman difinalisasi begitu seluruh 3 slot Pengawas menyetujui.
     */
    public function approve(PengajuanPenghapusanPinjaman $pengajuan, string $catatan, User $aktor): PengajuanPenghapusanPinjaman
    {
        $catatan = trim($catatan);

        return DB::transaction(function () use ($pengajuan, $catatan, $aktor) {
            $locked = PengajuanPenghapusanPinjaman::with(['pinjaman.anggota.user', 'anggota.user'])
                ->lockForUpdate()
                ->findOrFail($pengajuan->id);

            $slot = $this->validasiHakProses($locked, $aktor);
            $statusSebelum = $locked->status;

            $locked->update([
                "approved_pengawas_{$slot}_by" => $aktor->id,
                "approved_pengawas_{$slot}_at" => now(),
                "catatan_pengawas_{$slot}" => $catatan,
            ]);

            $locked->refresh();
            $jumlahSetuju = $locked->jumlahPengawasSetuju();

            AuditLog::catat(
                aksi: "penghapusan_pinjaman_approve_pengawas_{$slot}",
                keterangan: "Penghapusan pinjaman #{$locked->pinjaman_id} ({$locked->anggota->nama}) disetujui oleh Pengawas {$slot} ({$aktor->name}) ({$jumlahSetuju}/3 Pengawas setuju).",
                dataLama: ['status' => $statusSebelum],
                dataBaru: [
                    'slot_pengawas' => $slot,
                    'jumlah_setuju' => $jumlahSetuju,
                    "catatan_pengawas_{$slot}" => $catatan,
                ],
                userId: $aktor->id,
            );

            if ($locked->semuaPengawasSetuju()) {
                return $this->eksekusiFinalisasiPenghapusan($locked, $aktor, $statusSebelum);
            }

            return $locked;
        });
    }

    /**
     * Tolak pengajuan penghapusan pinjaman oleh salah satu Pengawas (1, 2, atau 3).
     * Satu penolakan saja langsung menghentikan pengajuan ('ditolak') dan penagihan pinjaman tetap dilanjutkan.
     */
    public function reject(PengajuanPenghapusanPinjaman $pengajuan, string $catatan, User $aktor): PengajuanPenghapusanPinjaman
    {
        $catatan = trim($catatan);

        return DB::transaction(function () use ($pengajuan, $catatan, $aktor) {
            $locked = PengajuanPenghapusanPinjaman::with(['pinjaman.anggota', 'anggota'])
                ->lockForUpdate()
                ->findOrFail($pengajuan->id);

            $slot = $this->validasiHakProses($locked, $aktor);

            $statusLama = $locked->status;
            $tahap = "pengawas_{$slot}";

            $locked->update([
                'status' => 'ditolak',
                'ditolak_oleh_user_id' => $aktor->id,
                'ditolak_pada' => now(),
                'tahap_ditolak' => $tahap,
                'catatan_tolak' => $catatan,
            ]);

            AuditLog::catat(
                aksi: 'penghapusan_pinjaman_ditolak',
                keterangan: "Pengajuan penghapusan pinjaman #{$locked->pinjaman_id} ({$locked->anggota->nama}) ditolak oleh Pengawas {$slot} ({$aktor->name}). Penagihan angsuran pinjaman tetap dilanjutkan. Catatan: {$catatan}",
                dataLama: ['status' => $statusLama],
                dataBaru: ['status' => 'ditolak', 'tahap_ditolak' => $tahap, 'catatan_tolak' => $catatan],
                userId: $aktor->id,
            );

            return $locked->refresh();
        });
    }

    /**
     * Validasi hak proses user & kembalikan level slot Pengawas (1, 2, atau 3) yang akan dicatat.
     */
    private function validasiHakProses(PengajuanPenghapusanPinjaman $pengajuan, User $aktor): int
    {
        if (! $pengajuan->isBerjalan()) {
            throw new RuntimeException('Pengajuan penghapusan ini sudah selesai diproses.');
        }

        if ($pengajuan->anggota?->user_id && $pengajuan->anggota->user_id === $aktor->id) {
            throw new RuntimeException('Anda tidak dapat memproses pengajuan penghapusan milik Anda sendiri.');
        }

        if (! $aktor->hasRole('super_admin') && $pengajuan->pengaju_user_id === $aktor->id) {
            throw new RuntimeException('Anda tidak dapat menyetujui atau menolak pengajuan yang Anda ajukan sendiri.');
        }

        if ($aktor->hasRole('super_admin')) {
            $levelSendiri = $aktor->levelPengawas();
            if (in_array($levelSendiri, [1, 2, 3], true) && ! $pengajuan->sudahDisetujuiLevel($levelSendiri)) {
                return $levelSendiri;
            }

            foreach ([1, 2, 3] as $slot) {
                if (! $pengajuan->sudahDisetujuiLevel($slot)) {
                    return $slot;
                }
            }

            throw new RuntimeException('Seluruh slot persetujuan Pengawas sudah terisi.');
        }

        if (! $aktor->can('penghapusan-pinjaman.approve-pengawas')) {
            throw new RuntimeException('Hanya Badan Pengawas (Pengawas 1, 2, atau 3) yang dapat memproses pengajuan ini.');
        }

        $level = $aktor->levelPengawas();
        if (! in_array($level, [1, 2, 3], true)) {
            throw new RuntimeException('Akun Anda belum terhubung ke level Pengawas 1, 2, atau 3.');
        }

        if ($pengajuan->sudahDisetujuiLevel($level)) {
            throw new RuntimeException("Persetujuan Pengawas {$level} sudah tercatat pada pengajuan ini.");
        }

        if (in_array($aktor->id, [
            $pengajuan->approved_pengawas_1_by,
            $pengajuan->approved_pengawas_2_by,
            $pengajuan->approved_pengawas_3_by,
        ], true)) {
            throw new RuntimeException('Akun Pengawas yang sama tidak dapat menyetujui lebih dari satu slot.');
        }

        return $level;
    }

    /**
     * Finalisasi penghapusan pinjaman setelah ketiga Pengawas (1, 2, dan 3) menyetujui:
     * 1. Hitung ulang snapshot sisa pokok terkini (jaga bila ada angsuran masuk sebelum finalisasi).
     * 2. Tandai seluruh sisa angsuran & angsuran_percepatan belum_bayar -> dihapusbukukan.
     * 3. Tandai pinjaman -> dihapusbukukan.
     * 4. Opsi 4A: Nonaktifkan anggota & user agar tidak ditagih iuran wajib bulanan baru,
     *    namun simpanan lama tetap utuh mengendap sebagai kewajiban simpanan di Neraca.
     */
    private function eksekusiFinalisasiPenghapusan(
        PengajuanPenghapusanPinjaman $locked,
        User $aktor,
        string $statusSebelum = 'diajukan',
    ): PengajuanPenghapusanPinjaman {
        // Urutan lock kanonik: Anggota -> Angsuran -> Pinjaman (anti AB-BA deadlock dengan angsuran/resign).
        $anggota = Anggota::lockForUpdate()->findOrFail($locked->anggota_id);

        Angsuran::where('pinjaman_id', $locked->pinjaman_id)
            ->where('status', 'belum_bayar')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $pinjaman = Pinjaman::lockForUpdate()->findOrFail($locked->pinjaman_id);
        if ($pinjaman->status !== 'aktif') {
            throw new RuntimeException("Pinjaman #{$pinjaman->id} sudah tidak berstatus Aktif (status saat ini: {$pinjaman->status}).");
        }

        // Hitung ulang sisa pokok aktual saat finalisasi agar selalu akurat 100% terhadap Neraca
        $rincianAktual = $this->hitungRincianPinjaman($pinjaman);
        if ($rincianAktual['sisa_pokok'] <= 0) {
            throw new RuntimeException('Pinjaman ini sudah tidak memiliki sisa pokok yang belum dibayar.');
        }

        $nomorDokumen = $locked->nomor_dokumen
            ?? app(PenomoranDokumenService::class)->berikutnya(
                PenomoranDokumenService::JENIS_PENGHAPUSAN_PINJAMAN,
                now()
            );

        // 1. Ubah sisa angsuran biasa yang belum_bayar -> dihapusbukukan
        Angsuran::where('pinjaman_id', $pinjaman->id)
            ->where('status', 'belum_bayar')
            ->update(['status' => 'dihapusbukukan']);

        // 2. Ubah sisa angsuran_percepatan aktif yang belum_bayar -> dihapusbukukan
        $pengajuanPercepatanAktif = $pinjaman->pengajuanPercepatan()->where('status', 'aktif')->pluck('id');
        if ($pengajuanPercepatanAktif->isNotEmpty()) {
            AngsuranPercepatan::whereIn('pengajuan_percepatan_id', $pengajuanPercepatanAktif)
                ->where('status', 'belum_bayar')
                ->update(['status' => 'dihapusbukukan']);
        }

        // 3. Ubah status pinjaman -> dihapusbukukan
        $pinjaman->update(['status' => 'dihapusbukukan']);

        // 4. Opsi 4A: Nonaktifkan anggota & user login agar tidak muncul tagihan simpanan wajib bulanan baru,
        // sementara saldo simpanan yang sudah masuk tetap mengendap utuh (tidak dihapus/dihanguskan).
        $statusAnggotaLama = $anggota->status;
        if ($anggota->status === 'aktif') {
            $anggota->update(['status' => 'nonaktif']);
        }
        if ($anggota->user_id) {
            $userNonaktif = User::find($anggota->user_id);
            if ($userNonaktif) {
                $userNonaktif->update(['status' => 'nonaktif']);
                $userNonaktif->tokens()->delete();
            }
        }

        $waktuFinal = now();
        $locked->update([
            'nomor_dokumen' => $nomorDokumen,
            'total_pokok_terbayar' => $rincianAktual['total_pokok_terbayar'],
            'total_bunga_terbayar' => $rincianAktual['total_bunga_terbayar'],
            'sisa_cicilan' => $rincianAktual['sisa_cicilan'],
            'sisa_pokok' => $rincianAktual['sisa_pokok'],
            'sisa_bunga' => $rincianAktual['sisa_bunga'],
            'sisa_total_tagihan' => $rincianAktual['sisa_total_tagihan'],
            'status' => 'disetujui',
            'disetujui_pada' => $waktuFinal,
        ]);

        AuditLog::catat(
            aksi: 'penghapusan_pinjaman_disetujui_final',
            keterangan: "Penghapusan pinjaman #{$pinjaman->id} ({$anggota->nama}) DISETUJUI FINAL (3/3 Pengawas setuju, diselesaikan oleh {$aktor->name}) dengan dokumen {$nomorDokumen}. "
                .'Sisa pokok dihapusbukukan: '.WaPesan::rupiah($rincianAktual['sisa_pokok'])
                ." ({$rincianAktual['sisa_cicilan']}x angsuran). Status anggota diubah dari '{$statusAnggotaLama}' menjadi 'nonaktif' (simpanan tetap mengendap).",
            dataLama: [
                'status_pengajuan' => $statusSebelum,
                'status_pinjaman' => 'aktif',
                'status_anggota' => $statusAnggotaLama,
            ],
            dataBaru: [
                'status_pengajuan' => 'disetujui',
                'nomor_dokumen' => $nomorDokumen,
                'status_pinjaman' => 'dihapusbukukan',
                'status_anggota' => $anggota->status,
                'sisa_pokok_dihapus' => $rincianAktual['sisa_pokok'],
                'sisa_bunga_dibatalkan' => $rincianAktual['sisa_bunga'],
                'diselesaikan_oleh' => $aktor->name,
            ],
            userId: $aktor->id,
        );

        return $locked->refresh();
    }
}
