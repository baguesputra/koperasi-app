<?php

namespace App\Support;

/**
 * Katalog terpusat seluruh aksi audit log agar pengelompokan modul,
 * tingkat keparahan, pencarian, sheet Excel, dan UI selalu sinkron.
 */
class AuditCatalog
{
    public const KATEGORI = [
        'pinjaman' => 'Pinjaman',
        'percepatan' => 'Perubahan Tenor',
        'simpanan' => 'Simpanan',
        'tabungan' => 'Tabungan Anggota',
        'angsuran' => 'Angsuran',
        'shu' => 'SHU Tahunan',
        'limit' => 'Limit Pinjaman',
        'keuangan' => 'Keuangan & Kas',
        'anggota' => 'Anggota & Resign',
        'pengguna' => 'Manajemen Pengguna',
        'role' => 'Hak Akses & Role',
        'pengaturan' => 'Pengaturan Sistem',
        'auth' => 'Autentikasi & Keamanan',
        'migrasi' => 'Migrasi & Pemeliharaan',
    ];

    public const TINGKAT_LABEL = [
        'kritis' => 'Kritis',
        'peringatan' => 'Peringatan',
        'normal' => 'Normal',
    ];

    public const AKSI = [
        // Pinjaman
        'pinjaman_diajukan' => ['label' => 'Ajukan Pinjaman', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_diedit' => ['label' => 'Edit Pengajuan Pinjaman', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],
        'pinjaman_dibatalkan_pemohon' => ['label' => 'Batalkan Pengajuan (Pemohon)', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],
        'pinjaman_pencairan_dibatalkan' => ['label' => 'Batalkan Pencairan Pinjaman (Bendahara)', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'pinjaman_teruskan_admin' => ['label' => 'Verifikasi Pinjaman (Sekretaris)', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_tolak_admin' => ['label' => 'Tolak Pinjaman (Sekretaris)', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],
        'pinjaman_setujui_bendahara' => ['label' => 'Setujui Pinjaman (Bendahara)', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_tolak_bendahara' => ['label' => 'Tolak Pinjaman (Bendahara)', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],
        'pinjaman_setujui_ketua' => ['label' => 'Setujui Pinjaman (Ketua)', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_tolak_ketua' => ['label' => 'Tolak Pinjaman (Ketua)', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],
        'pinjaman_dicairkan' => ['label' => 'Pencairan Pinjaman (Bendahara)', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_cair' => ['label' => 'Pencairan Pinjaman', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'pinjaman_cair_bendahara' => ['label' => 'Pencairan Pinjaman (Bendahara)', 'kategori' => 'pinjaman', 'tingkat' => 'normal'],
        'penghapusan_pinjaman_diajukan' => ['label' => 'Ajukan Penghapusan Pinjaman', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'penghapusan_pinjaman_approve_pengawas_3' => ['label' => 'Setujui Penghapusan Pinjaman (Pengawas 3)', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'penghapusan_pinjaman_approve_pengawas_2' => ['label' => 'Setujui Penghapusan Pinjaman (Pengawas 2)', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'penghapusan_pinjaman_approve_pengawas_1' => ['label' => 'Setujui Penghapusan Pinjaman (Pengawas 1)', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'penghapusan_pinjaman_disetujui_final' => ['label' => 'Finalisasi Penghapusan Pinjaman (3/3 Pengawas)', 'kategori' => 'pinjaman', 'tingkat' => 'kritis'],
        'penghapusan_pinjaman_ditolak' => ['label' => 'Tolak Penghapusan Pinjaman', 'kategori' => 'pinjaman', 'tingkat' => 'peringatan'],

        // Perubahan Tenor
        'percepatan_diajukan' => ['label' => 'Ajukan Perubahan Tenor', 'kategori' => 'percepatan', 'tingkat' => 'normal'],
        'percepatan_setujui_bendahara' => ['label' => 'Setujui Perubahan Tenor (Bendahara)', 'kategori' => 'percepatan', 'tingkat' => 'normal'],
        'percepatan_tolak_bendahara' => ['label' => 'Tolak Perubahan Tenor (Bendahara)', 'kategori' => 'percepatan', 'tingkat' => 'peringatan'],
        'percepatan_setujui_ketua' => ['label' => 'Setujui Perubahan Tenor (Ketua)', 'kategori' => 'percepatan', 'tingkat' => 'normal'],
        'percepatan_tolak_ketua' => ['label' => 'Tolak Perubahan Tenor (Ketua)', 'kategori' => 'percepatan', 'tingkat' => 'peringatan'],

        // Simpanan
        'simpanan_konfirmasi_massal' => ['label' => 'Konfirmasi Simpanan Massal', 'kategori' => 'simpanan', 'tingkat' => 'normal'],
        'simpanan_bayar_dimuka' => ['label' => 'Bayar Simpanan di Muka (6 Bulan)', 'kategori' => 'simpanan', 'tingkat' => 'normal'],
        'simpanan_konfirmasi_dibatalkan' => ['label' => 'Rollback Konfirmasi Simpanan', 'kategori' => 'simpanan', 'tingkat' => 'kritis'],

        // Tabungan Anggota
        'tabungan_rekening_diajukan' => ['label' => 'Ajukan Buka Rekening Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_rekening_disetujui_admin' => ['label' => 'Verifikasi Rekening Tabungan (Sekretaris)', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_rekening_disetujui_bendahara' => ['label' => 'Tinjauan Rekening Tabungan (Bendahara)', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_rekening_disetujui' => ['label' => 'Setujui & Aktifkan Rekening Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_rekening_ditolak' => ['label' => 'Tolak Buka Rekening Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'peringatan'],
        'tabungan_setor_diajukan' => ['label' => 'Ajukan Setor Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_setor_disetujui' => ['label' => 'Verifikasi Setor Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_setor_tunai' => ['label' => 'Catat Setor Tunai Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_tarik_diajukan' => ['label' => 'Ajukan Penarikan Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_tutup_diajukan' => ['label' => 'Ajukan Tutup Rekening Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'peringatan'],
        'tabungan_tarik_disetujui_admin' => ['label' => 'Verifikasi Penarikan Tabungan (Sekretaris)', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_tarik_disetujui_bendahara' => ['label' => 'Tinjauan Penarikan Tabungan (Bendahara)', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_tarik_disetujui_ketua' => ['label' => 'Persetujuan Penarikan Tabungan (Ketua)', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_tarik_disetujui' => ['label' => 'Cairkan Penarikan Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],
        'tabungan_rekening_ditutup' => ['label' => 'Tutup Rekening Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'peringatan'],
        'tabungan_transaksi_ditolak' => ['label' => 'Tolak Transaksi Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'peringatan'],
        'tabungan_transaksi_dibatalkan' => ['label' => 'Batalkan Transaksi Tabungan', 'kategori' => 'tabungan', 'tingkat' => 'kritis'],
        'tabungan_bunga_diposting' => ['label' => 'Posting Bunga Tabungan Bulanan', 'kategori' => 'tabungan', 'tingkat' => 'normal'],

        // Angsuran
        'angsuran_konfirmasi_massal' => ['label' => 'Konfirmasi Angsuran Massal', 'kategori' => 'angsuran', 'tingkat' => 'normal'],
        'angsuran_konfirmasi_percepatan' => ['label' => 'Konfirmasi Angsuran (Perubahan Tenor)', 'kategori' => 'angsuran', 'tingkat' => 'normal'],
        'angsuran_konfirmasi_dibatalkan' => ['label' => 'Rollback Konfirmasi Angsuran', 'kategori' => 'angsuran', 'tingkat' => 'kritis'],

        // SHU Tahunan
        'shu_periode_dibuat' => ['label' => 'Buat Periode SHU', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_dihitung' => ['label' => 'Hitung Distribusi SHU', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_persen_diubah' => ['label' => 'Ubah Persentase Komponen SHU', 'kategori' => 'shu', 'tingkat' => 'peringatan'],
        'shu_rincian_pengelola_disimpan' => ['label' => 'Simpan Rincian SHU Pengurus & Pengawas', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_diajukan' => ['label' => 'Ajukan Periode SHU', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_dikembalikan' => ['label' => 'Kembalikan Periode SHU ke Draft', 'kategori' => 'shu', 'tingkat' => 'peringatan'],
        'shu_difinalisasi' => ['label' => 'Finalisasi Periode SHU', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_batas_pilihan_diubah' => ['label' => 'Ubah Batas Pilihan Penyaluran SHU', 'kategori' => 'shu', 'tingkat' => 'peringatan'],
        'shu_default_cairkan_diterapkan' => ['label' => 'Terapkan Default Dicairkan SHU Lewat Batas', 'kategori' => 'shu', 'tingkat' => 'peringatan'],
        'shu_pilihan_cairkan' => ['label' => 'Pilih Penyaluran SHU Dicairkan', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_ditabungkan' => ['label' => 'Konversi SHU ke Tabungan Anggota', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_dibayar' => ['label' => 'Pembayaran SHU Anggota', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_batch_dicairkan' => ['label' => 'Pencairan Batch Transfer SHU', 'kategori' => 'shu', 'tingkat' => 'normal'],
        'shu_komponen_dibayar' => ['label' => 'Pembayaran Komponen SHU Non-Anggota', 'kategori' => 'shu', 'tingkat' => 'normal'],

        // Limit Pinjaman
        'limit_diajukan' => ['label' => 'Ajukan Kenaikan Limit', 'kategori' => 'limit', 'tingkat' => 'normal'],
        'limit_setujui_bendahara' => ['label' => 'Setujui Kenaikan Limit (Bendahara)', 'kategori' => 'limit', 'tingkat' => 'normal'],
        'limit_tolak_bendahara' => ['label' => 'Tolak Kenaikan Limit (Bendahara)', 'kategori' => 'limit', 'tingkat' => 'peringatan'],
        'setujui_pengajuan_limit' => ['label' => 'Setujui Kenaikan Limit (Ketua)', 'kategori' => 'limit', 'tingkat' => 'normal'],
        'limit_ditolak' => ['label' => 'Tolak Kenaikan Limit (Ketua)', 'kategori' => 'limit', 'tingkat' => 'peringatan'],
        'update_limit_custom_anggota' => ['label' => 'Ubah Limit Khusus Anggota', 'kategori' => 'limit', 'tingkat' => 'peringatan'],

        // Keuangan & Kas
        'pengeluaran_dicatat' => ['label' => 'Catat Pengeluaran Kas', 'kategori' => 'keuangan', 'tingkat' => 'normal'],
        'kas_dibatalkan' => ['label' => 'Batalkan Transaksi Kas (Storno)', 'kategori' => 'keuangan', 'tingkat' => 'kritis'],
        'penuhi_pagu_kas_kecil' => ['label' => 'Penuhi Pagu Kas Kecil', 'kategori' => 'keuangan', 'tingkat' => 'normal'],
        'pinjaman_talangan_kembali' => ['label' => 'Pengembalian Talangan Pinjaman', 'kategori' => 'keuangan', 'tingkat' => 'normal'],
        'klaim_diajukan' => ['label' => 'Ajukan Klaim Dana Sosial (Legacy)', 'kategori' => 'keuangan', 'tingkat' => 'normal'],
        'klaim_setujui_bendahara' => ['label' => 'Setujui Klaim Dana Sosial (Bendahara)', 'kategori' => 'keuangan', 'tingkat' => 'normal'],
        'klaim_disetujui' => ['label' => 'Setujui Klaim Dana Sosial', 'kategori' => 'keuangan', 'tingkat' => 'normal'],

        // Anggota & Resign
        'aktivasi_diajukan' => ['label' => 'Ajukan Aktivasi Anggota', 'kategori' => 'anggota', 'tingkat' => 'normal'],
        'aktivasi_disetujui' => ['label' => 'Setujui Aktivasi Anggota', 'kategori' => 'anggota', 'tingkat' => 'normal'],
        'aktivasi_ditolak' => ['label' => 'Tolak Aktivasi Anggota', 'kategori' => 'anggota', 'tingkat' => 'peringatan'],
        'anggota_resign' => ['label' => 'Proses Resign Anggota', 'kategori' => 'anggota', 'tingkat' => 'peringatan'],
        'anggota_resign_menunggu' => ['label' => 'Resign Menunggu Pelunasan', 'kategori' => 'anggota', 'tingkat' => 'peringatan'],
        'resign_dicairkan' => ['label' => 'Cairkan Pengembalian Dana Resign', 'kategori' => 'anggota', 'tingkat' => 'normal'],
        'anggota_aktifkan_kembali' => ['label' => 'Reaktivasi Anggota', 'kategori' => 'anggota', 'tingkat' => 'normal'],
        'akses_rincian_anggota' => ['label' => 'Akses Rincian Data Anggota', 'kategori' => 'anggota', 'tingkat' => 'normal'],

        // Manajemen Pengguna
        'tambah_pengguna' => ['label' => 'Tambah Pengguna Baru', 'kategori' => 'pengguna', 'tingkat' => 'normal'],
        'update_pengguna' => ['label' => 'Ubah Data Pengguna', 'kategori' => 'pengguna', 'tingkat' => 'normal'],
        'ubah_status_pengguna' => ['label' => 'Ubah Status Aktif Pengguna', 'kategori' => 'pengguna', 'tingkat' => 'kritis'],
        'reset_password_pengguna' => ['label' => 'Reset Password Pengguna', 'kategori' => 'pengguna', 'tingkat' => 'kritis'],
        'reset_pin_pengguna' => ['label' => 'Reset PIN Pengguna', 'kategori' => 'pengguna', 'tingkat' => 'kritis'],
        'hapus_pengguna' => ['label' => 'Hapus Pengguna', 'kategori' => 'pengguna', 'tingkat' => 'kritis'],

        // Hak Akses & Role
        'tambah_role' => ['label' => 'Tambah Role Baru', 'kategori' => 'role', 'tingkat' => 'normal'],
        'update_role' => ['label' => 'Ubah Role', 'kategori' => 'role', 'tingkat' => 'peringatan'],
        'update_permission_role' => ['label' => 'Ubah Hak Akses (Permission) Role', 'kategori' => 'role', 'tingkat' => 'kritis'],
        'hapus_role' => ['label' => 'Hapus Role', 'kategori' => 'role', 'tingkat' => 'kritis'],

        // Pengaturan Sistem
        'tambah_limit_pinjaman' => ['label' => 'Tambah Rentang Limit Pinjaman', 'kategori' => 'pengaturan', 'tingkat' => 'normal'],
        'update_limit_pinjaman' => ['label' => 'Ubah Rentang Limit Pinjaman', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'hapus_limit_pinjaman' => ['label' => 'Hapus Rentang Limit Pinjaman', 'kategori' => 'pengaturan', 'tingkat' => 'kritis'],
        'tambah_tenor' => ['label' => 'Tambah Rentang Tenor', 'kategori' => 'pengaturan', 'tingkat' => 'normal'],
        'update_tenor' => ['label' => 'Ubah Rentang Tenor', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'hapus_tenor' => ['label' => 'Hapus Rentang Tenor', 'kategori' => 'pengaturan', 'tingkat' => 'kritis'],
        'update_bunga' => ['label' => 'Ubah Persentase Bunga Pinjaman', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'update_bunga_tabungan' => ['label' => 'Ubah Suku Bunga Tabungan', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'update_setting_tabungan' => ['label' => 'Ubah Ketentuan Tabungan', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'update_setting_simpanan' => ['label' => 'Ubah Nominal Simpanan', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'update_setting_kas' => ['label' => 'Ubah Pengaturan Kas', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],
        'update_chip_nominal' => ['label' => 'Ubah Chip Nominal Cepat', 'kategori' => 'pengaturan', 'tingkat' => 'peringatan'],

        // Autentikasi & Keamanan
        'sso_login' => ['label' => 'Login SSO GATE Berhasil', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'sso_login_failed' => ['label' => 'Login SSO GATE Gagal', 'kategori' => 'auth', 'tingkat' => 'kritis'],
        'setup_pin' => ['label' => 'Atur / Ubah PIN Keamanan', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'security_alert_pin_lockout' => ['label' => 'Peringatan Keamanan: PIN Terkunci', 'kategori' => 'auth', 'tingkat' => 'kritis'],
        'sinkron_gate' => ['label' => 'Sinkronisasi Anggota GATE', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'sinkron_gate_berhasil' => ['label' => 'Sinkronisasi Anggota GATE', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'sinkron_gate_login' => ['label' => 'Sinkronisasi Profil GATE saat Login', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'sinkron_gate_login_gagal' => ['label' => 'Sinkronisasi GATE saat Login Gagal', 'kategori' => 'auth', 'tingkat' => 'peringatan'],
        'sinkron_gate_nonaktif' => ['label' => 'Nonaktifkan Anggota Hasil Sinkron GATE', 'kategori' => 'auth', 'tingkat' => 'peringatan'],
        'sinkron_master' => ['label' => 'Sinkronisasi Master Organisasi GATE', 'kategori' => 'auth', 'tingkat' => 'normal'],
        'sinkron_master_gate' => ['label' => 'Sinkronisasi Master Organisasi GATE', 'kategori' => 'auth', 'tingkat' => 'normal'],

        // Migrasi & Pemeliharaan
        'migrasi_simpanan' => ['label' => 'Migrasi Simpanan Excel', 'kategori' => 'migrasi', 'tingkat' => 'normal'],
        'migrasi_pinjaman' => ['label' => 'Migrasi Pinjaman Excel', 'kategori' => 'migrasi', 'tingkat' => 'normal'],
        'koreksi_tanggal_migrasi' => ['label' => 'Koreksi Tanggal Migrasi', 'kategori' => 'migrasi', 'tingkat' => 'normal'],
        'perbaiki_tanggal_migrasi' => ['label' => 'Perbaiki Tanggal Migrasi', 'kategori' => 'migrasi', 'tingkat' => 'normal'],
        'reset_pinjaman_migrasi' => ['label' => 'Reset Data Pinjaman Migrasi', 'kategori' => 'migrasi', 'tingkat' => 'kritis'],
        'reset_migrasi_pinjaman' => ['label' => 'Reset Migrasi Pinjaman', 'kategori' => 'migrasi', 'tingkat' => 'kritis'],
        'reset_migrasi_simpanan' => ['label' => 'Reset Migrasi Simpanan', 'kategori' => 'migrasi', 'tingkat' => 'kritis'],
        'bersih_jurnal_yatim_migrasi' => ['label' => 'Bersihkan Jurnal Yatim Migrasi', 'kategori' => 'migrasi', 'tingkat' => 'kritis'],
        'hapus_dummy_seeder' => ['label' => 'Hapus Data Dummy Seeder', 'kategori' => 'migrasi', 'tingkat' => 'kritis'],
    ];

    public static function daftarKategori(bool $sertakanMigrasi = true): array
    {
        if ($sertakanMigrasi) {
            return self::KATEGORI;
        }

        return array_filter(
            self::KATEGORI,
            fn (string $label, string $kode) => $kode !== 'migrasi',
            ARRAY_FILTER_USE_BOTH
        );
    }

    public static function semuaAksi(): array
    {
        return self::AKSI;
    }

    /**
     * Metadata lengkap aksi audit (terdaftar maupun fallback otomatis).
     *
     * @return array{aksi: string, label: string, kategori: string, kategori_label: string, tingkat: string, tingkat_label: string}
     */
    public static function info(string $aksi): array
    {
        $terdaftar = self::AKSI[$aksi] ?? null;

        if ($terdaftar !== null) {
            $kat = $terdaftar['kategori'];
            $tingkat = $terdaftar['tingkat'];

            return [
                'aksi' => $aksi,
                'label' => $terdaftar['label'],
                'kategori' => $kat,
                'kategori_label' => self::KATEGORI[$kat] ?? ucfirst($kat),
                'tingkat' => $tingkat,
                'tingkat_label' => self::TINGKAT_LABEL[$tingkat] ?? ucfirst($tingkat),
            ];
        }

        $kat = self::kategoriDariPrefix($aksi);
        $tingkat = self::tingkatDariNama($aksi);

        return [
            'aksi' => $aksi,
            'label' => ucwords(str_replace('_', ' ', $aksi)),
            'kategori' => $kat,
            'kategori_label' => self::KATEGORI[$kat] ?? ucfirst($kat),
            'tingkat' => $tingkat,
            'tingkat_label' => self::TINGKAT_LABEL[$tingkat] ?? ucfirst($tingkat),
        ];
    }

    public static function kategoriAksi(string $aksi): string
    {
        return self::info($aksi)['kategori'];
    }

    public static function labelKategori(string $aksi): string
    {
        return self::info($aksi)['kategori_label'];
    }

    /**
     * @return array<int, string>
     */
    public static function aksiByKategori(string $kategori): array
    {
        $hasil = [];
        foreach (self::AKSI as $aksi => $meta) {
            if ($meta['kategori'] === $kategori) {
                $hasil[] = $aksi;
            }
        }

        return $hasil;
    }

    /**
     * @return array<int, string>
     */
    public static function aksiByTingkat(string $tingkat): array
    {
        $hasil = [];
        foreach (self::AKSI as $aksi => $meta) {
            if ($meta['tingkat'] === $tingkat) {
                $hasil[] = $aksi;
            }
        }

        return $hasil;
    }

    /**
     * @return array<int, string>
     */
    public static function aksiMigrasi(): array
    {
        return self::aksiByKategori('migrasi');
    }

    public static function isMigrasi(string $aksi): bool
    {
        if (isset(self::AKSI[$aksi])) {
            return self::AKSI[$aksi]['kategori'] === 'migrasi';
        }

        return str_contains($aksi, 'migrasi');
    }

    /**
     * Cari kode aksi yang label atau kategori-nya mengandung kata kunci (case-insensitive).
     *
     * @return array<int, string>
     */
    public static function cariAksiByLabel(string $kataKunci): array
    {
        $jarum = mb_strtolower(trim($kataKunci));
        if ($jarum === '') {
            return [];
        }

        $hasil = [];
        foreach (self::AKSI as $aksi => $meta) {
            $label = mb_strtolower($meta['label']);
            $katLabel = mb_strtolower(self::KATEGORI[$meta['kategori']] ?? $meta['kategori']);
            if (str_contains($label, $jarum) || str_contains($katLabel, $jarum)) {
                $hasil[] = $aksi;
            }
        }

        return $hasil;
    }

    /**
     * Pengelompokan sheet untuk AuditLogExport.
     *
     * @return array<string, array<int, string>>
     */
    public static function grupSheetExcel(): array
    {
        return [
            'Pinjaman & Tenor' => ['pinjaman', 'percepatan'],
            'Simpanan & Angsuran' => ['simpanan', 'angsuran'],
            'Tabungan Anggota' => ['tabungan'],
            'SHU Tahunan' => ['shu'],
            'Kenaikan Limit' => ['limit'],
            'Keuangan & Kas' => ['keuangan'],
            'Keanggotaan & User' => ['anggota', 'pengguna', 'role'],
            'Pengaturan Sistem' => ['pengaturan'],
            'Autentikasi & Keamanan' => ['auth'],
            'Migrasi & Pemeliharaan' => ['migrasi'],
        ];
    }

    private static function kategoriDariPrefix(string $aksi): string
    {
        return match (true) {
            str_starts_with($aksi, 'shu_') => 'shu',
            str_starts_with($aksi, 'penghapusan_pinjaman_'), str_starts_with($aksi, 'pinjaman_') => 'pinjaman',
            str_starts_with($aksi, 'percepatan_') => 'percepatan',
            str_starts_with($aksi, 'simpanan_') => 'simpanan',
            str_starts_with($aksi, 'tabungan_') => 'tabungan',
            str_starts_with($aksi, 'angsuran_') => 'angsuran',
            str_starts_with($aksi, 'migrasi_'), str_contains($aksi, '_migrasi') => 'migrasi',
            str_contains($aksi, 'limit_') || $aksi === 'setujui_pengajuan_limit' => 'limit',
            str_starts_with($aksi, 'pengeluaran_'), str_starts_with($aksi, 'kas_'), str_starts_with($aksi, 'klaim_') => 'keuangan',
            str_starts_with($aksi, 'aktivasi_'), str_starts_with($aksi, 'anggota_'), str_contains($aksi, 'resign') => 'anggota',
            str_ends_with($aksi, '_pengguna') => 'pengguna',
            str_ends_with($aksi, '_role') => 'role',
            str_starts_with($aksi, 'sso_'), str_starts_with($aksi, 'sinkron_'), str_starts_with($aksi, 'security_'), $aksi === 'setup_pin' => 'auth',
            default => 'pengaturan',
        };
    }

    private static function tingkatDariNama(string $aksi): string
    {
        if (str_contains($aksi, 'hapus_') || str_contains($aksi, 'dibatalkan') || str_contains($aksi, 'lockout') || str_contains($aksi, 'failed')) {
            return 'kritis';
        }

        if (str_contains($aksi, 'tolak') || str_contains($aksi, 'resign') || str_starts_with($aksi, 'update_')) {
            return 'peringatan';
        }

        return 'normal';
    }
}
