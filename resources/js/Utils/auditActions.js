// Label, warna modul, tingkat keparahan, serta formatter forensik audit log.
// TabAuditLog & AuditDetailDrawer mengutamakan metadata dari backend (AuditCatalog);
// peta di bawah menjadi fallback lokal yang sinkron.

export const KATEGORI = {
    pinjaman: 'Pinjaman',
    percepatan: 'Perubahan Tenor',
    simpanan: 'Simpanan',
    tabungan: 'Tabungan Anggota',
    angsuran: 'Angsuran',
    shu: 'SHU Tahunan',
    limit: 'Limit Pinjaman',
    keuangan: 'Keuangan & Kas',
    pengeluaran: 'Keuangan & Kas',
    anggota: 'Anggota & Resign',
    pengguna: 'Manajemen Pengguna',
    role: 'Hak Akses & Role',
    pengaturan: 'Pengaturan Sistem',
    auth: 'Autentikasi & Keamanan',
    migrasi: 'Migrasi & Pemeliharaan',
};

export const KATEGORI_STYLE = {
    pinjaman: 'bg-brand-navy/10 text-brand-navy',
    percepatan: 'bg-indigo-50 text-indigo-700',
    simpanan: 'bg-pink-50 text-pink-700',
    tabungan: 'bg-emerald-50 text-emerald-700',
    angsuran: 'bg-cyan-50 text-cyan-700',
    shu: 'bg-teal-50 text-teal-700',
    limit: 'bg-violet-50 text-violet-700',
    keuangan: 'bg-orange-50 text-orange-700',
    pengeluaran: 'bg-orange-50 text-orange-700',
    anggota: 'bg-sky-50 text-sky-700',
    pengguna: 'bg-blue-50 text-blue-700',
    role: 'bg-fuchsia-50 text-fuchsia-700',
    pengaturan: 'bg-slate-100 text-slate-600',
    auth: 'bg-amber-50 text-amber-800',
    migrasi: 'bg-slate-100 text-slate-500',
};

export const OUTCOME_STYLE = {
    hijau: 'bg-brand-green-light text-brand-green-dark',
    merah: 'bg-red-50 text-red-600',
    biru: 'bg-blue-50 text-blue-700',
    kuning: 'bg-amber-50 text-amber-700',
    ungu: 'bg-purple-50 text-purple-700',
    abu: 'bg-slate-100 text-slate-600',
};

export const TINGKAT_STYLE = {
    kritis: {
        badge: 'bg-rose-50 text-rose-700 border-rose-200/80',
        dot: 'bg-rose-500',
        label: 'Kritis',
    },
    peringatan: {
        badge: 'bg-amber-50 text-amber-700 border-amber-200/80',
        dot: 'bg-amber-500',
        label: 'Peringatan',
    },
    normal: {
        badge: 'bg-slate-100 text-slate-600 border-slate-200/80',
        dot: 'bg-emerald-500',
        label: 'Normal',
    },
};

export const AKSI_MAP = {
    pinjaman_diajukan: { label: 'Ajukan Pinjaman', outcome: 'biru', kategori: 'pinjaman' },
    pinjaman_diedit: { label: 'Edit Pengajuan Pinjaman', outcome: 'kuning', kategori: 'pinjaman' },
    pinjaman_dibatalkan_pemohon: { label: 'Batalkan Pengajuan (Pemohon)', outcome: 'abu', kategori: 'pinjaman' },
    pinjaman_pencairan_dibatalkan: { label: 'Batalkan Pencairan Pinjaman (Bendahara)', outcome: 'merah', kategori: 'pinjaman' },
    pinjaman_teruskan_admin: { label: 'Verifikasi Pinjaman (Sekretaris)', outcome: 'hijau', kategori: 'pinjaman' },
    pinjaman_tolak_admin: { label: 'Tolak Pinjaman (Sekretaris)', outcome: 'merah', kategori: 'pinjaman' },
    pinjaman_setujui_bendahara: { label: 'Setujui Pinjaman (Bendahara)', outcome: 'hijau', kategori: 'pinjaman' },
    pinjaman_tolak_bendahara: { label: 'Tolak Pinjaman (Bendahara)', outcome: 'merah', kategori: 'pinjaman' },
    pinjaman_dicairkan: { label: 'Pencairan Pinjaman (Bendahara)', outcome: 'ungu', kategori: 'pinjaman' },
    pinjaman_cair_bendahara: { label: 'Cairkan Pinjaman (Bendahara)', outcome: 'ungu', kategori: 'pinjaman' },
    pinjaman_setujui_ketua: { label: 'Setujui Pinjaman (Ketua)', outcome: 'hijau', kategori: 'pinjaman' },
    pinjaman_tolak_ketua: { label: 'Tolak Pinjaman (Ketua)', outcome: 'merah', kategori: 'pinjaman' },
    pinjaman_cair: { label: 'Pencairan Pinjaman', outcome: 'ungu', kategori: 'pinjaman' },
    penghapusan_pinjaman_diajukan: { label: 'Ajukan Penghapusan Pinjaman', outcome: 'merah', kategori: 'pinjaman' },
    penghapusan_pinjaman_approve_pengawas_3: { label: 'Setujui Penghapusan Pinjaman (Pengawas 3)', outcome: 'merah', kategori: 'pinjaman' },
    penghapusan_pinjaman_approve_pengawas_2: { label: 'Setujui Penghapusan Pinjaman (Pengawas 2)', outcome: 'merah', kategori: 'pinjaman' },
    penghapusan_pinjaman_approve_pengawas_1: { label: 'Setujui Penghapusan Pinjaman (Pengawas 1)', outcome: 'merah', kategori: 'pinjaman' },
    penghapusan_pinjaman_disetujui_final: { label: 'Finalisasi Penghapusan Pinjaman (3/3 Pengawas)', outcome: 'merah', kategori: 'pinjaman' },
    penghapusan_pinjaman_ditolak: { label: 'Tolak Penghapusan Pinjaman', outcome: 'kuning', kategori: 'pinjaman' },

    percepatan_diajukan: { label: 'Ajukan Perubahan Tenor', outcome: 'biru', kategori: 'percepatan' },
    percepatan_setujui_bendahara: { label: 'Setujui Perubahan Tenor (Bendahara)', outcome: 'hijau', kategori: 'percepatan' },
    percepatan_tolak_bendahara: { label: 'Tolak Perubahan Tenor (Bendahara)', outcome: 'merah', kategori: 'percepatan' },
    percepatan_tolak_ketua: { label: 'Tolak Perubahan Tenor (Ketua)', outcome: 'merah', kategori: 'percepatan' },
    percepatan_setujui_ketua: { label: 'Setujui Perubahan Tenor (Ketua)', outcome: 'hijau', kategori: 'percepatan' },

    simpanan_konfirmasi_massal: { label: 'Konfirmasi Simpanan Massal', outcome: 'hijau', kategori: 'simpanan' },
    simpanan_bayar_dimuka: { label: 'Bayar Simpanan di Muka (6 Bulan)', outcome: 'hijau', kategori: 'simpanan' },
    simpanan_konfirmasi_dibatalkan: { label: 'Rollback Konfirmasi Simpanan', outcome: 'merah', kategori: 'simpanan' },

    tabungan_rekening_diajukan: { label: 'Ajukan Buka Rekening Tabungan', outcome: 'biru', kategori: 'tabungan' },
    tabungan_rekening_disetujui_admin: { label: 'Verifikasi Rekening Tabungan (Sekretaris)', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_rekening_disetujui_bendahara: { label: 'Tinjauan Rekening Tabungan (Bendahara)', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_rekening_disetujui: { label: 'Setujui & Aktifkan Rekening Tabungan', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_rekening_ditolak: { label: 'Tolak Buka Rekening Tabungan', outcome: 'merah', kategori: 'tabungan' },
    tabungan_setor_diajukan: { label: 'Ajukan Setor Tabungan', outcome: 'biru', kategori: 'tabungan' },
    tabungan_setor_disetujui: { label: 'Verifikasi Setor Tabungan', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_setor_tunai: { label: 'Catat Setor Tunai Tabungan', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_tarik_diajukan: { label: 'Ajukan Penarikan Tabungan', outcome: 'biru', kategori: 'tabungan' },
    tabungan_tutup_diajukan: { label: 'Ajukan Tutup Rekening Tabungan', outcome: 'kuning', kategori: 'tabungan' },
    tabungan_tarik_disetujui_admin: { label: 'Verifikasi Penarikan Tabungan (Sekretaris)', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_tarik_disetujui_bendahara: { label: 'Tinjauan Penarikan Tabungan (Bendahara)', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_tarik_disetujui_ketua: { label: 'Persetujuan Penarikan Tabungan (Ketua)', outcome: 'hijau', kategori: 'tabungan' },
    tabungan_tarik_disetujui: { label: 'Cairkan Penarikan Tabungan', outcome: 'ungu', kategori: 'tabungan' },
    tabungan_rekening_ditutup: { label: 'Tutup Rekening Tabungan', outcome: 'kuning', kategori: 'tabungan' },
    tabungan_transaksi_ditolak: { label: 'Tolak Transaksi Tabungan', outcome: 'merah', kategori: 'tabungan' },
    tabungan_transaksi_dibatalkan: { label: 'Batalkan Transaksi Tabungan', outcome: 'merah', kategori: 'tabungan' },
    tabungan_bunga_diposting: { label: 'Posting Bunga Tabungan Bulanan', outcome: 'hijau', kategori: 'tabungan' },

    angsuran_konfirmasi_massal: { label: 'Konfirmasi Angsuran Massal', outcome: 'hijau', kategori: 'angsuran' },
    angsuran_konfirmasi_dibatalkan: { label: 'Rollback Konfirmasi Angsuran', outcome: 'merah', kategori: 'angsuran' },
    angsuran_konfirmasi_percepatan: { label: 'Konfirmasi Angsuran (Perubahan Tenor)', outcome: 'hijau', kategori: 'angsuran' },

    shu_periode_dibuat: { label: 'Buat Periode SHU', outcome: 'biru', kategori: 'shu' },
    shu_dihitung: { label: 'Hitung Distribusi SHU', outcome: 'hijau', kategori: 'shu' },
    shu_persen_diubah: { label: 'Ubah Persentase Komponen SHU', outcome: 'kuning', kategori: 'shu' },
    shu_rincian_pengelola_disimpan: { label: 'Simpan Rincian SHU Pengurus & Pengawas', outcome: 'hijau', kategori: 'shu' },
    shu_diajukan: { label: 'Ajukan Periode SHU', outcome: 'biru', kategori: 'shu' },
    shu_dikembalikan: { label: 'Kembalikan Periode SHU ke Draft', outcome: 'kuning', kategori: 'shu' },
    shu_difinalisasi: { label: 'Finalisasi Periode SHU', outcome: 'hijau', kategori: 'shu' },
    shu_batas_pilihan_diubah: { label: 'Ubah Batas Pilihan Penyaluran SHU', outcome: 'kuning', kategori: 'shu' },
    shu_default_cairkan_diterapkan: { label: 'Terapkan Default Dicairkan SHU Lewat Batas', outcome: 'kuning', kategori: 'shu' },
    shu_pilihan_cairkan: { label: 'Pilih Penyaluran SHU Dicairkan', outcome: 'biru', kategori: 'shu' },
    shu_ditabungkan: { label: 'Konversi SHU ke Tabungan Anggota', outcome: 'hijau', kategori: 'shu' },
    shu_dibayar: { label: 'Pembayaran SHU Anggota', outcome: 'hijau', kategori: 'shu' },
    shu_batch_dicairkan: { label: 'Pencairan Batch Transfer SHU', outcome: 'hijau', kategori: 'shu' },
    shu_komponen_dibayar: { label: 'Pembayaran Komponen SHU Non-Anggota', outcome: 'hijau', kategori: 'shu' },

    limit_diajukan: { label: 'Ajukan Kenaikan Limit', outcome: 'biru', kategori: 'limit' },
    limit_setujui_bendahara: { label: 'Setujui Kenaikan Limit (Bendahara)', outcome: 'hijau', kategori: 'limit' },
    limit_tolak_bendahara: { label: 'Tolak Kenaikan Limit (Bendahara)', outcome: 'merah', kategori: 'limit' },
    setujui_pengajuan_limit: { label: 'Setujui Kenaikan Limit (Ketua)', outcome: 'hijau', kategori: 'limit' },
    limit_ditolak: { label: 'Tolak Kenaikan Limit (Ketua)', outcome: 'merah', kategori: 'limit' },
    update_limit_custom_anggota: { label: 'Ubah Limit Khusus Anggota', outcome: 'kuning', kategori: 'limit' },

    pengeluaran_dicatat: { label: 'Catat Pengeluaran Kas', outcome: 'kuning', kategori: 'keuangan' },
    kas_dibatalkan: { label: 'Batalkan Transaksi Kas (Storno)', outcome: 'merah', kategori: 'keuangan' },
    penuhi_pagu_kas_kecil: { label: 'Penuhi Pagu Kas Kecil', outcome: 'hijau', kategori: 'keuangan' },
    pinjaman_talangan_kembali: { label: 'Pengembalian Talangan Pinjaman', outcome: 'hijau', kategori: 'keuangan' },
    klaim_diajukan: { label: 'Ajukan Klaim Dana Sosial (Legacy)', outcome: 'biru', kategori: 'keuangan' },
    klaim_setujui_bendahara: { label: 'Setujui Klaim Dana Sosial (Bendahara)', outcome: 'hijau', kategori: 'keuangan' },
    klaim_disetujui: { label: 'Setujui Klaim Dana Sosial', outcome: 'hijau', kategori: 'keuangan' },

    aktivasi_diajukan: { label: 'Ajukan Aktivasi Anggota', outcome: 'biru', kategori: 'anggota' },
    aktivasi_disetujui: { label: 'Setujui Aktivasi Anggota', outcome: 'hijau', kategori: 'anggota' },
    aktivasi_ditolak: { label: 'Tolak Aktivasi Anggota', outcome: 'merah', kategori: 'anggota' },
    anggota_resign: { label: 'Proses Resign Anggota', outcome: 'merah', kategori: 'anggota' },
    anggota_resign_menunggu: { label: 'Resign Menunggu Pelunasan', outcome: 'kuning', kategori: 'anggota' },
    resign_dicairkan: { label: 'Cairkan Pengembalian Dana Resign', outcome: 'hijau', kategori: 'anggota' },
    anggota_aktifkan_kembali: { label: 'Reaktivasi Anggota', outcome: 'hijau', kategori: 'anggota' },
    akses_rincian_anggota: { label: 'Akses Rincian Data Anggota', outcome: 'abu', kategori: 'anggota' },

    tambah_pengguna: { label: 'Tambah Pengguna Baru', outcome: 'biru', kategori: 'pengguna' },
    update_pengguna: { label: 'Ubah Data Pengguna', outcome: 'kuning', kategori: 'pengguna' },
    reset_password_pengguna: { label: 'Reset Password Pengguna', outcome: 'merah', kategori: 'pengguna' },
    reset_pin_pengguna: { label: 'Reset PIN Pengguna', outcome: 'merah', kategori: 'pengguna' },
    ubah_status_pengguna: { label: 'Ubah Status Aktif Pengguna', outcome: 'merah', kategori: 'pengguna' },
    hapus_pengguna: { label: 'Hapus Pengguna', outcome: 'merah', kategori: 'pengguna' },

    tambah_role: { label: 'Tambah Role Baru', outcome: 'biru', kategori: 'role' },
    update_role: { label: 'Ubah Role', outcome: 'kuning', kategori: 'role' },
    update_permission_role: { label: 'Ubah Hak Akses (Permission) Role', outcome: 'merah', kategori: 'role' },
    hapus_role: { label: 'Hapus Role', outcome: 'merah', kategori: 'role' },

    update_limit_pinjaman: { label: 'Ubah Rentang Limit Pinjaman', outcome: 'kuning', kategori: 'pengaturan' },
    tambah_limit_pinjaman: { label: 'Tambah Rentang Limit Pinjaman', outcome: 'biru', kategori: 'pengaturan' },
    hapus_limit_pinjaman: { label: 'Hapus Rentang Limit Pinjaman', outcome: 'merah', kategori: 'pengaturan' },
    update_setting_kas: { label: 'Ubah Pengaturan Kas', outcome: 'kuning', kategori: 'pengaturan' },
    tambah_tenor: { label: 'Tambah Rentang Tenor', outcome: 'biru', kategori: 'pengaturan' },
    update_tenor: { label: 'Ubah Rentang Tenor', outcome: 'kuning', kategori: 'pengaturan' },
    hapus_tenor: { label: 'Hapus Rentang Tenor', outcome: 'merah', kategori: 'pengaturan' },
    update_bunga: { label: 'Ubah Persentase Bunga Pinjaman', outcome: 'kuning', kategori: 'pengaturan' },
    update_bunga_tabungan: { label: 'Ubah Suku Bunga Tabungan', outcome: 'kuning', kategori: 'pengaturan' },
    update_setting_tabungan: { label: 'Ubah Ketentuan Tabungan', outcome: 'kuning', kategori: 'pengaturan' },
    update_setting_simpanan: { label: 'Ubah Nominal Simpanan', outcome: 'kuning', kategori: 'pengaturan' },
    update_chip_nominal: { label: 'Ubah Chip Nominal Cepat', outcome: 'kuning', kategori: 'pengaturan' },

    sso_login: { label: 'Login SSO GATE Berhasil', outcome: 'hijau', kategori: 'auth' },
    sso_login_failed: { label: 'Login SSO GATE Gagal', outcome: 'merah', kategori: 'auth' },
    setup_pin: { label: 'Atur / Ubah PIN Keamanan', outcome: 'biru', kategori: 'auth' },
    security_alert_pin_lockout: { label: 'Peringatan Keamanan: PIN Terkunci', outcome: 'merah', kategori: 'auth' },
    sinkron_gate: { label: 'Sinkronisasi Anggota GATE', outcome: 'hijau', kategori: 'auth' },
    sinkron_gate_berhasil: { label: 'Sinkronisasi Anggota GATE', outcome: 'hijau', kategori: 'auth' },
    sinkron_gate_login: { label: 'Sinkronisasi Profil GATE saat Login', outcome: 'hijau', kategori: 'auth' },
    sinkron_gate_login_gagal: { label: 'Sinkronisasi GATE saat Login Gagal', outcome: 'kuning', kategori: 'auth' },
    sinkron_gate_nonaktif: { label: 'Nonaktifkan Anggota Hasil Sinkron GATE', outcome: 'kuning', kategori: 'auth' },
    sinkron_master: { label: 'Sinkronisasi Master Organisasi GATE', outcome: 'hijau', kategori: 'auth' },
    sinkron_master_gate: { label: 'Sinkronisasi Master Organisasi GATE', outcome: 'hijau', kategori: 'auth' },

    migrasi_simpanan: { label: 'Migrasi Simpanan Excel', outcome: 'abu', kategori: 'migrasi' },
    migrasi_pinjaman: { label: 'Migrasi Pinjaman Excel', outcome: 'abu', kategori: 'migrasi' },
    koreksi_tanggal_migrasi: { label: 'Koreksi Tanggal Migrasi', outcome: 'abu', kategori: 'migrasi' },
    perbaiki_tanggal_migrasi: { label: 'Perbaiki Tanggal Migrasi', outcome: 'abu', kategori: 'migrasi' },
    reset_pinjaman_migrasi: { label: 'Reset Data Pinjaman Migrasi', outcome: 'merah', kategori: 'migrasi' },
    reset_migrasi_pinjaman: { label: 'Reset Migrasi Pinjaman', outcome: 'merah', kategori: 'migrasi' },
    reset_migrasi_simpanan: { label: 'Reset Migrasi Simpanan', outcome: 'merah', kategori: 'migrasi' },
    bersih_jurnal_yatim_migrasi: { label: 'Bersihkan Jurnal Yatim Migrasi', outcome: 'merah', kategori: 'migrasi' },
    hapus_dummy_seeder: { label: 'Hapus Data Dummy Seeder', outcome: 'merah', kategori: 'migrasi' },
};

function fallbackLabel(aksi) {
    return String(aksi ?? '')
        .split('_')
        .map((kata) => kata.charAt(0).toUpperCase() + kata.slice(1))
        .join(' ');
}

export function infoAksi(aksi, log = null) {
    const terdaftar = AKSI_MAP[aksi];
    const kategori = log?.kategori ?? terdaftar?.kategori ?? null;
    const label = log?.aksi_label ?? terdaftar?.label ?? fallbackLabel(aksi);
    const tingkat = log?.tingkat ?? 'normal';
    const tingkatMeta = TINGKAT_STYLE[tingkat] ?? TINGKAT_STYLE.normal;

    return {
        label,
        kategori,
        kategoriLabel: log?.kategori_label ?? (kategori ? (KATEGORI[kategori] ?? fallbackLabel(kategori)) : null),
        kategoriStyle: (kategori && KATEGORI_STYLE[kategori]) ? KATEGORI_STYLE[kategori] : 'bg-slate-100 text-slate-600',
        outcome: terdaftar?.outcome ?? 'abu',
        outcomeStyle: OUTCOME_STYLE[terdaftar?.outcome ?? 'abu'] ?? OUTCOME_STYLE.abu,
        tingkat,
        tingkatLabel: log?.tingkat_label ?? tingkatMeta.label,
        tingkatBadge: tingkatMeta.badge,
        tingkatDot: tingkatMeta.dot,
    };
}

export function inisialNama(nama) {
    return String(nama ?? '?')
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((kata) => kata.charAt(0).toUpperCase())
        .join('');
}

export function waktuRelatif(isoOrTanggal) {
    if (!isoOrTanggal) return '';

    let waktu = new Date(isoOrTanggal);
    if (Number.isNaN(waktu.getTime()) && typeof isoOrTanggal === 'string') {
        waktu = new Date(isoOrTanggal.replace(/(\d{2}) (\w{3}) (\d{4})/, '$2 $1 $3'));
    }

    if (Number.isNaN(waktu.getTime())) return String(isoOrTanggal);

    const selisih = Math.max(0, Date.now() - waktu.getTime());
    const menit = Math.floor(selisih / 60000);
    const jam = Math.floor(menit / 60);
    const hari = Math.floor(jam / 24);
    const bulan = Math.floor(hari / 30);

    if (menit < 1) return 'Baru saja';
    if (menit < 60) return `${menit} menit lalu`;
    if (jam < 24) return `${jam} jam lalu`;
    if (hari < 30) return `${hari} hari lalu`;
    if (bulan < 12) return `${bulan} bulan lalu`;
    return `${Math.floor(bulan / 12)} tahun lalu`;
}

export function parseUserAgent(ua) {
    if (!ua) {
        return { browser: 'Internal', os: 'Sistem / CLI', ringkas: 'Internal / Sistem' };
    }

    const s = String(ua);
    let browser = 'Browser';
    if (s.includes('Edg/')) browser = 'Microsoft Edge';
    else if (s.includes('OPR/') || s.includes('Opera')) browser = 'Opera';
    else if (s.includes('Chrome/') && !s.includes('Chromium/')) browser = 'Google Chrome';
    else if (s.includes('Firefox/')) browser = 'Mozilla Firefox';
    else if (s.includes('Safari/') && !s.includes('Chrome/')) browser = 'Safari';
    else if (s.includes('Dart/') || s.includes('Flutter')) browser = 'Aplikasi Mobile';
    else if (s.includes('Symfony') || s.includes('Laravel') || s.includes('curl')) browser = 'HTTP Client / API';

    let os = 'Perangkat Lain';
    if (s.includes('Windows NT 10.0') || s.includes('Windows NT 11.0')) os = 'Windows';
    else if (s.includes('Windows')) os = 'Windows';
    else if (s.includes('Android')) os = 'Android';
    else if (s.includes('iPhone') || s.includes('iPad')) os = 'iOS';
    else if (s.includes('Macintosh') || s.includes('Mac OS X')) os = 'macOS';
    else if (s.includes('Linux')) os = 'Linux';

    return { browser, os, ringkas: `${browser} • ${os}` };
}

const SINGKATAN_FIELD = {
    ip: 'IP',
    id: 'ID',
    wa: 'WA',
    pin: 'PIN',
    shu: 'SHU',
    sso: 'SSO',
    url: 'URL',
    ua: 'User Agent',
    no: 'No.',
};

export function formatFieldLabel(key) {
    return String(key ?? '')
        .split('_')
        .filter(Boolean)
        .map((part) => {
            const lower = part.toLowerCase();
            if (SINGKATAN_FIELD[lower]) return SINGKATAN_FIELD[lower];
            return lower.charAt(0).toUpperCase() + lower.slice(1);
        })
        .join(' ');
}

const rupiahFormatter = new Intl.NumberFormat('id-ID');

export function formatNilaiAudit(key, nilai) {
    if (nilai === null || nilai === undefined) return '—';
    if (typeof nilai === 'boolean') return nilai ? 'Ya' : 'Tidak';
    if (nilai === '') return '(kosong)';

    if (typeof nilai === 'object') {
        if (Array.isArray(nilai)) {
            if (nilai.length === 0) return '(kosong)';
            if (nilai.every((v) => typeof v !== 'object')) {
                return nilai.join(', ');
            }
        }
        return JSON.stringify(nilai, null, 2);
    }

    const num = typeof nilai === 'number' ? nilai : (/^-?\d+(\.\d+)?$/.test(String(nilai).trim()) ? Number(nilai) : null);
    const keyStr = String(key ?? '');

    if (num !== null && Number.isFinite(num)) {
        const isPersen = /persen|persentase|rate/i.test(keyStr);
        if (isPersen) {
            return `${num}%`;
        }

        const isNominal = /nominal|jumlah|saldo|limit|total|tagihan|pokok|wajib|tabungan|shu_bersih|shortfall|biaya|simpanan|pengembalian|angsuran|pencairan|dana_sosial|terpakai|kembali_/i.test(keyStr)
            && !/id$|bulan|tenor|jumlah_bulan|count|urutan|cicilan_ke|hari|menit/i.test(keyStr);

        if (isNominal) {
            return `Rp ${rupiahFormatter.format(num)}`;
        }
    }

    return String(nilai);
}
