import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import {
    AlertTriangle,
    ArrowDownCircle,
    ArrowLeft,
    ArrowRight,
    ArrowUpCircle,
    CheckCircle2,
    ChevronDown,
    Clock,
    ExternalLink,
    Eye,
    EyeOff,
    HandCoins,
    Landmark,
    Percent,
    PiggyBank,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    Wallet,
    X,
    XCircle,
} from 'lucide-react';
import Card from '@/Components/ui/Card';
import Nominal, { usePrivasiNominal } from '@/Components/ui/Nominal';
import ShuNotifikasiCard from '@/Pages/Portal/Partials/ShuNotifikasiCard';

const VALID_TABS = ['pinjaman', 'simpanan', 'tabungan', 'shu'];

const NAMA_BULAN_ID = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

function formatBulanPeriode(ym) {
    if (!ym || typeof ym !== 'string') return '-';
    const match = ym.match(/^(\d{4})-(\d{2})$/);
    if (!match) return ym;
    const bulanIdx = Number(match[2]) - 1;
    const nama = NAMA_BULAN_ID[bulanIdx];
    return nama ? `${nama} ${match[1]}` : ym;
}

function maskRekening(nomor, tampil) {
    if (!nomor) return '-';
    const teks = String(nomor);
    if (tampil) return teks;
    if (teks.length <= 4) return '••••';
    return `•••• ${teks.slice(-4)}`;
}

function formatBunga(persen) {
    const val = Number(persen ?? 0);
    if (!Number.isFinite(val)) return '0%';
    return `${val.toLocaleString('id-ID', { maximumFractionDigits: 2 })}%`;
}

const statusLabel = {
    diajukan: 'Diajukan',
    approved_admin: 'Diteruskan Sekretaris',
    approved_bendahara: 'Disetujui Bendahara',
    approved_ketua: 'Menunggu Pencairan',
    aktif: 'Aktif',
    lunas: 'Lunas',
    ditolak: 'Ditolak',
    dibatalkan: 'Dibatalkan',
    dihapusbukukan: 'Dihapusbukukan',
};

const statusStyle = {
    aktif: 'bg-sky-50 text-sky-700 border-sky-200',
    lunas: 'bg-emerald-50 text-brand-green-dark border-emerald-200',
    ditolak: 'bg-rose-50 text-rose-700 border-rose-200',
    dibatalkan: 'bg-slate-100 text-slate-600 border-slate-200',
    diajukan: 'bg-amber-50 text-amber-800 border-amber-200',
    approved_admin: 'bg-sky-50 text-sky-700 border-sky-200',
    approved_bendahara: 'bg-amber-50 text-amber-800 border-amber-200',
    approved_ketua: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    dihapusbukukan: 'bg-rose-50 text-rose-700 border-rose-200',
};

const statusIcon = {
    aktif: Clock,
    lunas: CheckCircle2,
    ditolak: XCircle,
    dibatalkan: XCircle,
    diajukan: Clock,
    approved_admin: Clock,
    approved_bendahara: Clock,
    approved_ketua: CheckCircle2,
    dihapusbukukan: XCircle,
};

const statusTabunganLabel = {
    aktif: 'Aktif',
    diajukan: 'Menunggu Verifikasi',
    ditutup: 'Ditutup',
};

const statusTabunganBadge = {
    aktif: 'bg-emerald-50 text-brand-green-dark border-emerald-200',
    diajukan: 'bg-amber-50 text-amber-800 border-amber-200',
    ditutup: 'bg-slate-100 text-slate-600 border-slate-200',
};

export default function Riwayat({
    pinjaman = [],
    simpanan = [],
    tabunganRekening = null,
    tabunganTransaksi = [],
    tabunganBunga = [],
    riwayatShu = [],
    rekeningTersimpan = [],
    userHasPin = false,
    tabAwal = null,
    daftarBulanTersedia = [],
    bulanFilter = null,
    ringkasan = {},
}) {
    const { auth, flash } = usePage().props;
    const [tab, setTab] = useState(() => (VALID_TABS.includes(tabAwal) ? tabAwal : 'pinjaman'));
    const [statusDitutup, setStatusDitutup] = useState(false);
    const [nominalTampil, alihNominal] = usePrivasiNominal();

    useEffect(() => {
        setStatusDitutup(false);
    }, [flash?.status]);

    useEffect(() => {
        if (VALID_TABS.includes(tabAwal)) {
            setTab(tabAwal);
        }
    }, [tabAwal]);

    function pilihTab(tabBaru) {
        setTab(tabBaru);
        if (typeof window !== 'undefined' && window.history?.replaceState) {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabBaru);
            window.history.replaceState(window.history.state, '', url.toString());
        }
    }

    const adaShuButuhAksi = riwayatShu.some(
        (s) => s.status_bayar !== 'sudah' && (s.pilihan_anggota === 'belum' || (s.pilihan_anggota === 'cairkan' && !s.rekening_nomor))
    );

    const sisaPinjamanAktif = ringkasan.sisa_pinjaman_aktif ?? 0;
    const jumlahAktif = ringkasan.total_pinjaman_aktif ?? pinjaman.filter((p) => p.status === 'aktif').length;
    const jumlahLunas = ringkasan.total_pinjaman_lunas ?? 0;
    const totalSimpanan = ringkasan.total_simpanan_terkumpul ?? 0;
    const saldoTabungan = ringkasan.saldo_tabungan ?? 0;
    const totalBungaTabungan = ringkasan.total_bunga_tabungan ?? 0;
    const totalShu = ringkasan.total_shu_semua ?? 0;
    const jumlahPeriodeShu = ringkasan.jumlah_periode_shu ?? riwayatShu.length;

    const eyeAction = (
        <button
            type="button"
            onClick={alihNominal}
            aria-label={nominalTampil ? 'Sembunyikan nominal' : 'Tampilkan nominal'}
            aria-pressed={nominalTampil}
            className="w-9 h-9 rounded-full flex items-center justify-center text-slate-600 hover:text-brand-navy active:scale-95 transition-all cursor-pointer"
        >
            {nominalTampil ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
        </button>
    );

    const heroTabs = [
        {
            key: 'pinjaman',
            kategori: 'Pinjaman',
            count: pinjaman.length,
            Icon: HandCoins,
            metricLabel: 'Sisa Pinjaman Aktif',
            nilai: sisaPinjamanAktif,
            subTeks: `${jumlahAktif} aktif \u2022 ${jumlahLunas} lunas`,
        },
        {
            key: 'simpanan',
            kategori: 'Simpanan',
            count: simpanan.length,
            Icon: PiggyBank,
            metricLabel: 'Total Simpanan',
            nilai: totalSimpanan,
            subTeks: 'Pokok & Wajib',
        },
        {
            key: 'tabungan',
            kategori: 'Tabungan',
            count: tabunganTransaksi.length,
            Icon: Wallet,
            metricLabel: 'Saldo Tabungan',
            nilai: saldoTabungan,
            subTeks: tabunganRekening
                ? <>Bunga +<Nominal nilai={totalBungaTabungan} tampil={nominalTampil} /></>
                : 'Belum ada rekening',
            subEmerald: Boolean(tabunganRekening),
        },
        {
            key: 'shu',
            kategori: 'SHU',
            count: riwayatShu.length,
            Icon: Sparkles,
            metricLabel: 'Total SHU',
            nilai: totalShu,
            subTeks: adaShuButuhAksi ? 'Perlu pilihan penyaluran' : `${jumlahPeriodeShu} periode buku`,
            dot: adaShuButuhAksi,
            subAmber: adaShuButuhAksi,
        },
    ];

    return (
        <AnggotaLayout mobileTitle="Riwayat Keuangan" backHref={route('portal.dashboard')} mobileAction={eyeAction}>
            <Head title="Riwayat Keuangan" />

            {/* Desktop Top Bar */}
            <div className="hidden sm:flex items-center justify-between gap-4 mb-5">
                <Link
                    href={route('portal.dashboard')}
                    className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-brand-navy transition-colors"
                >
                    <ArrowLeft size={16} aria-hidden="true" />
                    Kembali ke Beranda
                </Link>

                <button
                    type="button"
                    onClick={alihNominal}
                    aria-pressed={nominalTampil}
                    className="inline-flex items-center gap-2 px-3.5 py-2 rounded-full border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:text-brand-navy hover:border-slate-300 shadow-xs transition-colors cursor-pointer"
                >
                    {nominalTampil ? <EyeOff size={14} aria-hidden="true" /> : <Eye size={14} aria-hidden="true" />}
                    <span>{nominalTampil ? 'Sembunyikan Nominal' : 'Tampilkan Nominal'}</span>
                </button>
            </div>

            <div className="space-y-5">
                {/* Executive Navy Portfolio Hero + Single Unified Card Navigation */}
                <section className="relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-7 shadow-[0_18px_48px_-20px_rgba(13,27,48,0.5)] ring-1 ring-inset ring-white/10">
                    <div className="pointer-events-none absolute -top-20 -right-16 w-64 h-64 rounded-full bg-emerald-400/10 blur-3xl" />

                    <div className="relative z-10">
                        <h1 className="text-xl sm:text-2xl font-extrabold tracking-tight">
                            Riwayat Keuangan
                        </h1>
                        <p className="text-xs sm:text-sm text-slate-300 mt-1 leading-relaxed">
                            Pilih kartu kategori di bawah untuk melihat rincian pinjaman, simpanan, tabungan, atau pembagian SHU Anda.
                        </p>
                    </div>

                    <div
                        role="tablist"
                        aria-label="Kategori riwayat"
                        className="relative z-10 grid grid-cols-2 lg:grid-cols-4 gap-2.5 sm:gap-3 mt-5 pt-4 border-t border-white/10"
                    >
                        {heroTabs.map(({ key, kategori, count, Icon, metricLabel, nilai, subTeks, dot, subAmber, subEmerald }) => {
                            const active = tab === key;
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    role="tab"
                                    aria-selected={active}
                                    onClick={() => pilihTab(key)}
                                    className={`text-left rounded-xl sm:rounded-2xl p-3.5 sm:p-4 border transition-all cursor-pointer ${
                                        active
                                            ? 'bg-white text-slate-900 border-white shadow-[0_12px_28px_-12px_rgba(0,0,0,0.45)] ring-2 ring-emerald-400/90'
                                            : 'bg-white/[0.07] text-white border-white/15 hover:bg-white/[0.14] hover:border-white/30'
                                    }`}
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className={`inline-flex items-center gap-1.5 text-xs font-bold ${active ? 'text-brand-navy' : 'text-slate-100'}`}>
                                            <Icon size={14} className={active ? 'text-brand-navy' : 'text-emerald-300'} aria-hidden="true" />
                                            <span>{kategori}</span>
                                        </span>
                                        <span className="inline-flex items-center gap-1.5 shrink-0">
                                            {dot && (
                                                <span className="w-2 h-2 rounded-full bg-amber-400" aria-label="Perlu pilihan" />
                                            )}
                                            <span className={`px-1.5 py-0.5 rounded-full text-[11px] font-bold tabular-nums ${
                                                active
                                                    ? 'bg-brand-navy text-white'
                                                    : 'bg-white/15 text-slate-100'
                                            }`}>
                                                {count}
                                            </span>
                                        </span>
                                    </div>

                                    <p className={`text-[10px] font-semibold uppercase tracking-wider mt-2.5 ${active ? 'text-slate-500' : 'text-slate-300/90'}`}>
                                        {metricLabel}
                                    </p>
                                    <p className={`text-base sm:text-lg font-extrabold tabular-nums mt-0.5 break-words ${active ? 'text-slate-900' : 'text-white'}`}>
                                        <Nominal nilai={nilai} tampil={nominalTampil} />
                                    </p>
                                    <p className={`text-[11px] mt-1 tabular-nums ${
                                        subAmber
                                            ? (active ? 'text-amber-700 font-semibold' : 'text-amber-300 font-semibold')
                                            : subEmerald
                                                ? (active ? 'text-brand-green-dark font-semibold' : 'text-emerald-200')
                                                : (active ? 'text-slate-500' : 'text-slate-300')
                                    }`}>
                                        {subTeks}
                                    </p>
                                </button>
                            );
                        })}
                    </div>
                </section>

                {/* Flash Notification */}
                {flash?.status && !statusDitutup && (
                    <div
                        role="status"
                        className="rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 flex items-center justify-between gap-3 text-sm font-semibold text-emerald-900"
                    >
                        <div className="flex items-center gap-2.5 min-w-0">
                            <CheckCircle2 size={17} className="text-brand-green-dark shrink-0" aria-hidden="true" />
                            <span>{flash.status}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setStatusDitutup(true)}
                            aria-label="Tutup pemberitahuan"
                            className="p-1 rounded-lg text-emerald-700 hover:bg-emerald-100 shrink-0 cursor-pointer"
                        >
                            <X size={15} />
                        </button>
                    </div>
                )}

                {/* Tab Contents */}
                {tab === 'pinjaman' && (
                    <RiwayatPinjaman pinjaman={pinjaman} nominalTampil={nominalTampil} />
                )}

                {tab === 'simpanan' && (
                    <RiwayatSimpanan
                        simpanan={simpanan}
                        daftarBulanTersedia={daftarBulanTersedia}
                        bulanFilter={bulanFilter}
                        ringkasan={ringkasan}
                        nominalTampil={nominalTampil}
                    />
                )}

                {tab === 'tabungan' && (
                    <RiwayatTabungan
                        rekening={tabunganRekening}
                        transaksi={tabunganTransaksi}
                        bunga={tabunganBunga}
                        totalBunga={totalBungaTabungan}
                        nominalTampil={nominalTampil}
                    />
                )}

                {tab === 'shu' && (
                    <RiwayatShu
                        riwayatShu={riwayatShu}
                        rekeningTersimpan={rekeningTersimpan}
                        tabungan={tabunganRekening}
                        userHasPin={userHasPin}
                        nominalTampil={nominalTampil}
                        defaultAtasNama={auth?.user?.name ?? ''}
                    />
                )}
            </div>
        </AnggotaLayout>
    );
}

function RiwayatPinjaman({ pinjaman, nominalTampil }) {
    const [expandedId, setExpandedId] = useState(null);
    const [filterStatus, setFilterStatus] = useState('semua');

    const hitunganFilter = useMemo(() => {
        const aktifProses = pinjaman.filter((p) => ['diajukan', 'approved_admin', 'approved_bendahara', 'approved_ketua', 'aktif'].includes(p.status)).length;
        const lunas = pinjaman.filter((p) => p.status === 'lunas').length;
        const batalTolak = pinjaman.filter((p) => ['ditolak', 'dibatalkan', 'dihapusbukukan'].includes(p.status)).length;
        return {
            semua: pinjaman.length,
            aktif_proses: aktifProses,
            lunas,
            batal_tolak: batalTolak,
        };
    }, [pinjaman]);

    const daftarTampil = useMemo(() => {
        if (filterStatus === 'aktif_proses') {
            return pinjaman.filter((p) => ['diajukan', 'approved_admin', 'approved_bendahara', 'approved_ketua', 'aktif'].includes(p.status));
        }
        if (filterStatus === 'lunas') {
            return pinjaman.filter((p) => p.status === 'lunas');
        }
        if (filterStatus === 'batal_tolak') {
            return pinjaman.filter((p) => ['ditolak', 'dibatalkan', 'dihapusbukukan'].includes(p.status));
        }
        return pinjaman;
    }, [pinjaman, filterStatus]);

    if (pinjaman.length === 0) {
        return (
            <Card padding="lg" className="text-center py-10">
                <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3">
                    <HandCoins size={22} aria-hidden="true" />
                </div>
                <p className="text-sm font-bold text-slate-800">Belum Ada Riwayat Pinjaman</p>
                <p className="text-xs sm:text-sm text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
                    Seluruh pengajuan, jadwal angsuran, dan bukti pencairan pinjaman Anda akan tercatat di sini.
                </p>
                <Link
                    href={route('portal.pinjaman.create')}
                    className="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-navy text-white text-xs font-bold hover:opacity-95"
                >
                    Ajukan Pinjaman
                    <ArrowRight size={14} aria-hidden="true" />
                </Link>
            </Card>
        );
    }

    const filterChips = [
        { key: 'semua', label: 'Semua', count: hitunganFilter.semua },
        { key: 'aktif_proses', label: 'Aktif & Proses', count: hitunganFilter.aktif_proses },
        { key: 'lunas', label: 'Lunas', count: hitunganFilter.lunas },
        { key: 'batal_tolak', label: 'Ditolak / Batal', count: hitunganFilter.batal_tolak },
    ];

    return (
        <div className="space-y-4">
            {/* Filter Chip 0ms */}
            <div className="flex flex-wrap items-center gap-2">
                {filterChips.map(({ key, label, count }) => {
                    const active = filterStatus === key;
                    return (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setFilterStatus(key)}
                            aria-pressed={active}
                            className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                active
                                    ? 'bg-brand-navy text-white border-brand-navy'
                                    : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                            }`}
                        >
                            <span>{label}</span>
                            <span className={`tabular-nums ${active ? 'text-emerald-300' : 'text-slate-500'}`}>
                                ({count})
                            </span>
                        </button>
                    );
                })}
            </div>

            {daftarTampil.length === 0 ? (
                <Card padding="lg" className="text-center py-8">
                    <p className="text-sm font-semibold text-slate-700">Tidak ada pinjaman pada kategori ini.</p>
                    <button
                        type="button"
                        onClick={() => setFilterStatus('semua')}
                        className="mt-2 text-xs font-bold text-brand-navy hover:underline cursor-pointer"
                    >
                        Tampilkan semua pinjaman
                    </button>
                </Card>
            ) : (
                <div className="space-y-3">
                    {daftarTampil.map((p) => {
                        const isExpanded = expandedId === p.id;
                        const StatusIcon = statusIcon[p.status] ?? Clock;
                        const totalCicilan = p.total_cicilan ?? p.angsuran.length;
                        const lunasCicilan = p.lunas_cicilan ?? p.angsuran.filter((a) => a.status === 'lunas').length;
                        const progress = totalCicilan > 0 ? Math.round((lunasCicilan / totalCicilan) * 100) : 0;

                        const penolakanTeks = p.catatan_ketua || p.catatan_bendahara || p.catatan_admin;
                        const penolakanOleh = p.catatan_ketua
                            ? 'Ketua Koperasi'
                            : p.catatan_bendahara
                                ? 'Bendahara'
                                : p.catatan_admin
                                    ? 'Sekretaris'
                                    : null;

                        return (
                            <Card key={p.id} padding="none" className="overflow-hidden">
                                <button
                                    type="button"
                                    onClick={() => setExpandedId(isExpanded ? null : p.id)}
                                    aria-expanded={isExpanded}
                                    className="w-full flex items-start sm:items-center gap-3 sm:gap-4 p-4 sm:p-5 text-left hover:bg-slate-50/70 transition-colors cursor-pointer"
                                >
                                    <div className={`w-11 h-11 rounded-xl border flex items-center justify-center shrink-0 ${statusStyle[p.status] ?? 'bg-slate-100 text-slate-700 border-slate-200'}`}>
                                        <StatusIcon size={20} aria-hidden="true" />
                                    </div>

                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <p className="text-base sm:text-lg font-extrabold text-slate-900 tabular-nums break-words">
                                                <Nominal nilai={p.nominal} tampil={nominalTampil} />
                                            </p>
                                            <span className={`px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${statusStyle[p.status] ?? 'bg-slate-100 text-slate-700 border-slate-200'}`}>
                                                {statusLabel[p.status] ?? p.status}
                                            </span>
                                            {p.jumlah_terlambat > 0 && (
                                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                                    <AlertTriangle size={11} aria-hidden="true" />
                                                    {p.jumlah_terlambat} terlambat
                                                </span>
                                            )}
                                            {p.nomor_dokumen && (
                                                <span className="font-mono text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md">
                                                    {p.nomor_dokumen}
                                                </span>
                                            )}
                                        </div>

                                        <p className="text-xs sm:text-sm text-slate-600 mt-1">
                                            {p.tenor_bulan} bulan &bull; Bunga {formatBunga(p.persentase_bunga)}/bln &bull; Diajukan {p.tanggal_pengajuan}
                                        </p>

                                        {(p.nominal_diminta !== p.nominal || p.nominal_disetujui_bendahara || p.nominal_disetujui) && (
                                            <p className="text-xs text-slate-500 mt-1">
                                                Diminta <Nominal nilai={p.nominal_diminta} tampil={nominalTampil} />
                                                {p.nominal_disetujui_bendahara ? <> &rarr; Bendahara <Nominal nilai={p.nominal_disetujui_bendahara} tampil={nominalTampil} /></> : ''}
                                                {p.nominal_disetujui ? <> &rarr; Final <Nominal nilai={p.nominal_disetujui} tampil={nominalTampil} /></> : ''}
                                            </p>
                                        )}

                                        {p.status === 'aktif' && totalCicilan > 0 && (
                                            <div className="mt-2.5 max-w-md">
                                                <div className="flex items-center justify-between gap-3 text-[11px] font-semibold text-slate-600 mb-1 tabular-nums">
                                                    <span>{lunasCicilan}/{totalCicilan} cicilan lunas ({progress}%)</span>
                                                    <span className="text-brand-navy font-bold">
                                                        Sisa <Nominal nilai={p.sisa_tagihan ?? 0} tampil={nominalTampil} />
                                                    </span>
                                                </div>
                                                <div className="h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                                    <div className="h-full bg-brand-green rounded-full transition-all duration-300" style={{ width: `${progress}%` }} />
                                                </div>
                                                {p.cicilan_berikutnya && (
                                                    <p className={`text-[11px] mt-1.5 font-semibold ${p.cicilan_berikutnya.terlambat ? 'text-rose-700' : 'text-slate-500'}`}>
                                                        Tagihan berikutnya: Cicilan ke-{p.cicilan_berikutnya.cicilan_ke} (<Nominal nilai={p.cicilan_berikutnya.total_bayar} tampil={nominalTampil} />) &bull; {p.cicilan_berikutnya.tanggal_jatuh_tempo}
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex items-center gap-1.5 text-xs font-semibold text-slate-500 shrink-0 pt-1 sm:pt-0">
                                        <span className="hidden sm:inline">{isExpanded ? 'Tutup' : 'Rincian'}</span>
                                        <ChevronDown
                                            size={18}
                                            className={`transition-transform duration-200 ${isExpanded ? 'rotate-180 text-brand-navy' : ''}`}
                                            aria-hidden="true"
                                        />
                                    </div>
                                </button>

                                {isExpanded && (
                                    <div className="border-t border-slate-100 bg-slate-50/40">
                                        {/* Metadata Rincian */}
                                        {(p.keperluan || p.rekening?.bank || p.tanggal_pencairan || p.bukti_pencairan_url) && (
                                            <div className="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 border-b border-slate-100 bg-white">
                                                {p.keperluan && (
                                                    <div>
                                                        <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Keperluan</p>
                                                        <p className="text-sm font-medium text-slate-800 mt-1">{p.keperluan}</p>
                                                    </div>
                                                )}

                                                {p.rekening?.bank && (
                                                    <div>
                                                        <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Rekening Tujuan</p>
                                                        <p className="text-sm font-bold text-slate-800 mt-1">
                                                            {p.rekening.bank} &bull; <span className="font-mono">{maskRekening(p.rekening.no_rekening, nominalTampil)}</span>
                                                        </p>
                                                        <p className="text-xs text-slate-500">a.n. {p.rekening.atas_nama}</p>
                                                    </div>
                                                )}

                                                {(p.tanggal_pencairan || p.bukti_pencairan_url) && (
                                                    <div className="flex items-start justify-between gap-3 sm:block">
                                                        <div>
                                                            <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Pencairan Dana</p>
                                                            <p className="text-sm font-bold text-slate-800 mt-1">{p.tanggal_pencairan || '-'}</p>
                                                        </div>
                                                        {p.bukti_pencairan_url && (
                                                            <a
                                                                href={p.bukti_pencairan_url}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-brand-navy text-white text-xs font-bold hover:opacity-95"
                                                            >
                                                                Bukti Transfer
                                                                <ExternalLink size={12} aria-hidden="true" />
                                                            </a>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        )}

                                        {/* Callouts */}
                                        {p.status === 'approved_ketua' && (
                                            <div className="p-4 sm:px-5 bg-emerald-50 border-b border-emerald-100">
                                                <p className="text-sm font-bold text-emerald-900">Pinjaman Disetujui &mdash; Menunggu Pencairan Akhir Bulan</p>
                                                <p className="text-xs sm:text-sm text-emerald-800 mt-0.5 leading-relaxed">
                                                    Pengajuan pinjaman Anda telah disetujui Ketua Koperasi dan dijadwalkan cair pada akhir bulan oleh Bendahara. Notifikasi WhatsApp beserta bukti transfer akan dikirim setelah dana ditransfer.
                                                </p>
                                            </div>
                                        )}

                                        {p.status === 'ditolak' && penolakanTeks && (
                                            <div className="p-4 sm:px-5 bg-rose-50 border-b border-rose-100">
                                                <p className="text-xs font-bold uppercase tracking-wider text-rose-800">
                                                    Alasan Penolakan {penolakanOleh ? `(${penolakanOleh})` : ''}
                                                </p>
                                                <p className="text-sm text-rose-700 mt-1">{penolakanTeks}</p>
                                            </div>
                                        )}

                                        {p.status === 'dibatalkan' && (
                                            <div className="p-4 sm:px-5 bg-slate-100/80 border-b border-slate-200/70">
                                                <p className="text-xs font-bold uppercase tracking-wider text-slate-700">
                                                    Pengajuan Dibatalkan {p.dibatalkan_pada ? `(${p.dibatalkan_pada})` : ''}
                                                </p>
                                                <p className="text-sm text-slate-700 mt-1">{p.alasan_batal || 'Dibatalkan sebelum pencairan.'}</p>
                                            </div>
                                        )}

                                        {p.riwayatPerubahan?.length > 0 && (
                                            <div className="p-4 sm:px-5 bg-amber-50/90 border-b border-amber-100">
                                                <p className="text-xs font-bold uppercase tracking-wider text-amber-900 mb-2">
                                                    Riwayat Perubahan Tenor
                                                </p>
                                                <div className="space-y-2">
                                                    {p.riwayatPerubahan.map((r, i) => (
                                                        <div key={i} className="text-xs sm:text-sm text-amber-800">
                                                            <p className="font-semibold">
                                                                {r.tanggal} &mdash; {r.tipe} (tenor {r.tenor_lama} &rarr; {r.tenor_baru ?? '-'} bulan, berlaku {r.bulan_berlaku})
                                                            </p>
                                                            {r.jadwalLama.length > 0 && (
                                                                <details className="mt-1">
                                                                    <summary className="cursor-pointer text-xs font-semibold text-amber-900 underline">
                                                                        Lihat jadwal lama yang digantikan ({r.jadwalLama.length} cicilan)
                                                                    </summary>
                                                                    <div className="mt-1.5 pl-3 space-y-1 border-l-2 border-amber-200">
                                                                        {r.jadwalLama.map((jl) => (
                                                                            <p key={jl.cicilan_ke} className="text-xs text-amber-800">
                                                                                Cicilan ke-{jl.cicilan_ke}: <Nominal nilai={jl.total_bayar} tampil={nominalTampil} /> ({jl.status})
                                                                            </p>
                                                                        ))}
                                                                    </div>
                                                                </details>
                                                            )}
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {/* Jadwal Angsuran */}
                                        {p.angsuran.length === 0 ? (
                                            <p className="p-5 text-sm text-slate-500 bg-white">
                                                Jadwal angsuran belum tersedia karena pinjaman belum dicairkan.
                                            </p>
                                        ) : (
                                            <div className="bg-white">
                                                <div className="px-4 sm:px-5 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                                                    <p className="text-xs font-bold uppercase tracking-wider text-slate-600">
                                                        Jadwal Angsuran ({lunasCicilan}/{totalCicilan} Lunas)
                                                    </p>
                                                    <p className="text-xs font-semibold text-slate-600 tabular-nums">
                                                        Total terbayar: <strong className="text-slate-900"><Nominal nilai={p.total_terbayar ?? 0} tampil={nominalTampil} /></strong>
                                                    </p>
                                                </div>

                                                <div className="divide-y divide-slate-100">
                                                    {p.angsuran.map((a) => {
                                                        const lunas = a.status === 'lunas';
                                                        const terlambat = Boolean(a.terlambat);
                                                        return (
                                                            <div
                                                                key={a.cicilan_ke}
                                                                className={`flex items-center justify-between gap-3 px-4 sm:px-5 py-3 ${terlambat ? 'bg-rose-50/40' : ''}`}
                                                            >
                                                                <div className="flex items-center gap-3 min-w-0">
                                                                    {lunas ? (
                                                                        <CheckCircle2 size={18} className="text-brand-green shrink-0" aria-hidden="true" />
                                                                    ) : terlambat ? (
                                                                        <AlertTriangle size={18} className="text-rose-600 shrink-0" aria-hidden="true" />
                                                                    ) : (
                                                                        <Clock size={18} className="text-slate-400 shrink-0" aria-hidden="true" />
                                                                    )}

                                                                    <div className="min-w-0">
                                                                        <div className="flex items-center gap-2 flex-wrap">
                                                                            <p className="text-sm font-bold text-slate-800">
                                                                                Cicilan ke-{a.cicilan_ke}
                                                                            </p>
                                                                            <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                                                                lunas
                                                                                    ? 'bg-emerald-50 text-brand-green-dark border-emerald-200'
                                                                                    : terlambat
                                                                                        ? 'bg-rose-50 text-rose-700 border-rose-200'
                                                                                        : 'bg-slate-50 text-slate-600 border-slate-200'
                                                                            }`}>
                                                                                {lunas ? 'Lunas' : terlambat ? 'Terlambat' : 'Belum Bayar'}
                                                                            </span>
                                                                        </div>
                                                                        <p className="text-xs text-slate-500 mt-0.5">
                                                                            Jatuh tempo {a.tanggal_jatuh_tempo}
                                                                            {a.tanggal_konfirmasi_bayar && ` \u00b7 Dibayar ${a.tanggal_konfirmasi_bayar}`}
                                                                        </p>
                                                                    </div>
                                                                </div>

                                                                <div className="text-right shrink-0">
                                                                    <p className="text-sm font-extrabold text-slate-900 tabular-nums">
                                                                        <Nominal nilai={a.total_bayar} tampil={nominalTampil} />
                                                                    </p>
                                                                    {(a.nominal_pokok > 0 || a.nominal_bunga > 0) && (
                                                                        <p className="text-[11px] text-slate-500 tabular-nums mt-0.5">
                                                                            Pokok <Nominal nilai={a.nominal_pokok} tampil={nominalTampil} /> + Bunga <Nominal nilai={a.nominal_bunga} tampil={nominalTampil} />
                                                                        </p>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </Card>
                        );
                    })}
                </div>
            )}
        </div>
    );
}

function RiwayatSimpanan({ simpanan = [], daftarBulanTersedia = [], bulanFilter = null, ringkasan = {}, nominalTampil }) {
    const [jenisFilter, setJenisFilter] = useState('semua');
    const [bulanDipilih, setBulanDipilih] = useState(bulanFilter ?? '');

    useEffect(() => {
        setBulanDipilih(bulanFilter ?? '');
    }, [bulanFilter]);

    const daftarTampil = useMemo(() => {
        return simpanan.filter((s) => {
            if (jenisFilter !== 'semua' && s.jenis !== jenisFilter) return false;
            if (bulanDipilih && s.bulan_periode !== bulanDipilih) return false;
            return true;
        });
    }, [simpanan, jenisFilter, bulanDipilih]);

    const jumlahWajib = useMemo(() => simpanan.filter((s) => s.jenis === 'wajib').length, [simpanan]);
    const jumlahPokok = useMemo(() => simpanan.filter((s) => s.jenis === 'pokok').length, [simpanan]);
    const totalWajib = ringkasan.total_simpanan_wajib ?? simpanan.filter((s) => s.jenis === 'wajib').reduce((acc, s) => acc + s.jumlah, 0);
    const totalPokok = ringkasan.total_simpanan_pokok ?? simpanan.filter((s) => s.jenis === 'pokok').reduce((acc, s) => acc + s.jumlah, 0);

    const filterAktif = jenisFilter !== 'semua' || bulanDipilih !== '';

    return (
        <div className="space-y-4">
            {/* Strip Komposisi Simpanan Wajib vs Pokok */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <Card padding="normal" className="flex items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="w-10 h-10 rounded-xl bg-emerald-50 text-brand-green-dark border border-emerald-200/70 flex items-center justify-center shrink-0">
                            <TrendingUp size={18} aria-hidden="true" />
                        </div>
                        <div>
                            <p className="text-xs font-semibold text-slate-500">Simpanan Wajib</p>
                            <p className="text-base font-extrabold text-slate-900 tabular-nums">
                                <Nominal nilai={totalWajib} tampil={nominalTampil} />
                            </p>
                        </div>
                    </div>
                    <span className="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 tabular-nums shrink-0">
                        {jumlahWajib} setoran
                    </span>
                </Card>

                <Card padding="normal" className="flex items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="w-10 h-10 rounded-xl bg-slate-100 text-brand-navy border border-slate-200/80 flex items-center justify-center shrink-0">
                            <ShieldCheck size={18} aria-hidden="true" />
                        </div>
                        <div>
                            <p className="text-xs font-semibold text-slate-500">Simpanan Pokok</p>
                            <p className="text-base font-extrabold text-slate-900 tabular-nums">
                                <Nominal nilai={totalPokok} tampil={nominalTampil} />
                            </p>
                        </div>
                    </div>
                    <span className="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 tabular-nums shrink-0">
                        {jumlahPokok} setoran
                    </span>
                </Card>
            </div>

            {/* Filter Jenis & Periode Instan (0ms) */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="flex flex-wrap items-center gap-2">
                    {[
                        { key: 'semua', label: 'Semua', count: simpanan.length },
                        { key: 'wajib', label: 'Simpanan Wajib', count: jumlahWajib },
                        { key: 'pokok', label: 'Simpanan Pokok', count: jumlahPokok },
                    ].map(({ key, label, count }) => {
                        const active = jenisFilter === key;
                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setJenisFilter(key)}
                                aria-pressed={active}
                                className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                    active
                                        ? 'bg-brand-navy text-white border-brand-navy'
                                        : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                }`}
                            >
                                <span>{label}</span>
                                <span className={`tabular-nums ${active ? 'text-emerald-300' : 'text-slate-500'}`}>
                                    ({count})
                                </span>
                            </button>
                        );
                    })}
                </div>

                {daftarBulanTersedia.length > 0 && (
                    <div className="flex items-center gap-2">
                        <select
                            aria-label="Filter periode simpanan"
                            value={bulanDipilih}
                            onChange={(e) => setBulanDipilih(e.target.value)}
                            className="w-full sm:w-auto px-3.5 min-h-[40px] text-xs sm:text-sm font-semibold rounded-xl border border-slate-200 bg-white text-slate-700 focus:border-brand-green outline-none"
                        >
                            <option value="">Semua Periode</option>
                            {daftarBulanTersedia.map((b) => (
                                <option key={b} value={b}>{formatBulanPeriode(b)}</option>
                            ))}
                        </select>
                        {filterAktif && (
                            <button
                                type="button"
                                onClick={() => {
                                    setJenisFilter('semua');
                                    setBulanDipilih('');
                                }}
                                className="px-3 min-h-[40px] rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:text-brand-navy cursor-pointer shrink-0"
                            >
                                Reset
                            </button>
                        )}
                    </div>
                )}
            </div>

            {daftarTampil.length === 0 ? (
                <Card padding="lg" className="text-center py-10">
                    <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3">
                        <PiggyBank size={22} aria-hidden="true" />
                    </div>
                    <p className="text-sm font-bold text-slate-800">
                        {simpanan.length === 0 ? 'Belum Ada Riwayat Simpanan' : 'Tidak Ada Simpanan pada Filter Ini'}
                    </p>
                    <p className="text-xs sm:text-sm text-slate-500 mt-1">
                        {simpanan.length === 0
                            ? 'Setoran simpanan pokok dan simpanan wajib bulanan Anda akan muncul di sini.'
                            : 'Ubah filter jenis atau periode untuk melihat catatan setoran lainnya.'}
                    </p>
                </Card>
            ) : (
                <Card padding="none" className="divide-y divide-slate-100 overflow-hidden">
                    {daftarTampil.map((s, i) => {
                        const isPokok = s.jenis === 'pokok';
                        return (
                            <div key={s.id ?? `${s.bulan_periode}-${s.jenis}-${i}`} className="flex items-center gap-3 sm:gap-4 px-4 sm:px-5 py-3.5 sm:py-4">
                                <div className={`w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 ${
                                    isPokok
                                        ? 'bg-slate-100 text-brand-navy border-slate-200'
                                        : 'bg-emerald-50 text-brand-green-dark border-emerald-200'
                                }`}>
                                    {isPokok ? <ShieldCheck size={18} aria-hidden="true" /> : <TrendingUp size={18} aria-hidden="true" />}
                                </div>
                                <div className="flex-1 min-w-0">
                                    <div className="flex items-center gap-2 flex-wrap">
                                        <p className="text-sm sm:text-base font-bold text-slate-800">
                                            {isPokok ? 'Simpanan Pokok' : 'Simpanan Wajib'}
                                        </p>
                                        <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                            isPokok
                                                ? 'bg-slate-100 text-brand-navy border-slate-200'
                                                : 'bg-emerald-50 text-brand-green-dark border-emerald-200'
                                        }`}>
                                            {isPokok ? 'Pokok' : 'Wajib'}
                                        </span>
                                    </div>
                                    <p className="text-xs text-slate-500 mt-0.5">
                                        Periode {formatBulanPeriode(s.bulan_periode)} &bull; Dicatat {s.tanggal_input}
                                    </p>
                                </div>
                                <p className="text-sm sm:text-base font-extrabold text-slate-900 tabular-nums shrink-0">
                                    <Nominal nilai={s.jumlah} tampil={nominalTampil} />
                                </p>
                            </div>
                        );
                    })}
                </Card>
            )}
        </div>
    );
}

function RiwayatTabungan({ rekening, transaksi = [], bunga = [], totalBunga = 0, nominalTampil }) {
    const [subTab, setSubTab] = useState('mutasi');
    const [filterMutasi, setFilterMutasi] = useState('semua');

    const transaksiTampil = useMemo(() => {
        if (filterMutasi === 'masuk') return transaksi.filter((t) => t.is_kredit);
        if (filterMutasi === 'keluar') return transaksi.filter((t) => !t.is_kredit);
        return transaksi;
    }, [transaksi, filterMutasi]);

    if (!rekening) {
        return (
            <Card padding="lg" className="text-center py-10">
                <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3">
                    <Wallet size={22} aria-hidden="true" />
                </div>
                <p className="text-sm font-bold text-slate-800">Belum Memiliki Rekening Tabungan</p>
                <p className="text-xs sm:text-sm text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
                    Anda dapat membuka rekening tabungan anggota untuk menabung dan memperoleh bunga bulanan koperasi.
                </p>
                <Link
                    href={route('portal.tabungan.index')}
                    className="mt-4 inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-brand-navy text-white text-xs font-bold hover:opacity-95"
                >
                    Buka Menu Tabungan
                    <ArrowRight size={14} aria-hidden="true" />
                </Link>
            </Card>
        );
    }

    return (
        <div className="space-y-4">
            {/* Ringkasan Rekening */}
            <Card padding="lg" className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div className="space-y-1">
                    <div className="flex items-center gap-2 flex-wrap">
                        <Landmark size={16} className="text-brand-navy" aria-hidden="true" />
                        <p className="text-sm font-bold text-slate-900">
                            Rekening{' '}
                            <span className="font-mono">
                                {rekening.no_rekening ? maskRekening(rekening.no_rekening, nominalTampil) : '(Menunggu Verifikasi)'}
                            </span>
                        </p>
                        <span className={`px-2 py-0.5 rounded-full text-[11px] font-bold border ${statusTabunganBadge[rekening.status] ?? 'bg-slate-100 text-slate-600 border-slate-200'}`}>
                            {statusTabunganLabel[rekening.status] ?? rekening.status}
                        </span>
                    </div>
                    <p className="text-xs sm:text-sm text-slate-600 tabular-nums">
                        Saldo: <strong className="text-slate-900"><Nominal nilai={rekening.saldo ?? 0} tampil={nominalTampil} /></strong>
                        {' '}&bull; Total bunga diterima: <strong className="text-brand-green-dark">+<Nominal nilai={totalBunga} tampil={nominalTampil} /></strong>
                    </p>
                </div>

                <Link
                    href={route('portal.tabungan.index')}
                    className="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-xl bg-brand-navy text-white text-xs font-bold hover:opacity-95 shrink-0"
                >
                    Kelola / Setor / Tarik
                    <ArrowRight size={14} aria-hidden="true" />
                </Link>
            </Card>

            {/* Sub-tab & Filter */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div className="inline-flex items-center gap-1 bg-slate-100 p-1 rounded-xl border border-slate-200/70 w-full sm:w-auto">
                    <button
                        type="button"
                        onClick={() => setSubTab('mutasi')}
                        className={`flex-1 sm:flex-none px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                            subTab === 'mutasi' ? 'bg-white text-brand-navy shadow-xs' : 'text-slate-600 hover:text-brand-navy'
                        }`}
                    >
                        Mutasi ({transaksi.length})
                    </button>
                    <button
                        type="button"
                        onClick={() => setSubTab('bunga')}
                        className={`flex-1 sm:flex-none px-3.5 py-1.5 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                            subTab === 'bunga' ? 'bg-white text-brand-navy shadow-xs' : 'text-slate-600 hover:text-brand-navy'
                        }`}
                    >
                        Riwayat Bunga ({bunga.length})
                    </button>
                </div>

                {subTab === 'mutasi' && transaksi.length > 0 && (
                    <div className="flex flex-wrap items-center gap-1.5">
                        {[
                            { key: 'semua', label: 'Semua' },
                            { key: 'masuk', label: 'Dana Masuk' },
                            { key: 'keluar', label: 'Penarikan / Keluar' },
                        ].map(({ key, label }) => {
                            const active = filterMutasi === key;
                            return (
                                <button
                                    key={key}
                                    type="button"
                                    onClick={() => setFilterMutasi(key)}
                                    aria-pressed={active}
                                    className={`px-3 py-1.5 rounded-full text-xs font-bold border transition-colors cursor-pointer ${
                                        active
                                            ? 'bg-brand-navy text-white border-brand-navy'
                                            : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                    }`}
                                >
                                    {label}
                                </button>
                            );
                        })}
                    </div>
                )}
            </div>

            {subTab === 'mutasi' ? (
                transaksiTampil.length === 0 ? (
                    <Card padding="lg" className="text-center py-10">
                        <p className="text-sm font-semibold text-slate-700">
                            {transaksi.length === 0 ? 'Belum ada mutasi tabungan.' : 'Tidak ada mutasi pada filter ini.'}
                        </p>
                    </Card>
                ) : (
                    <Card padding="none" className="divide-y divide-slate-100 overflow-hidden">
                        {transaksiTampil.map((t) => {
                            const dibatalkan = Boolean(t.dibatalkan_pada);
                            return (
                                <div
                                    key={t.id}
                                    className={`flex items-center gap-3 sm:gap-4 px-4 sm:px-5 py-3.5 sm:py-4 ${dibatalkan ? 'bg-slate-50/80 opacity-80' : ''}`}
                                >
                                    <div className={`w-10 h-10 rounded-xl border flex items-center justify-center shrink-0 ${
                                        dibatalkan
                                            ? 'bg-slate-100 text-slate-500 border-slate-200'
                                            : t.is_kredit
                                                ? 'bg-emerald-50 text-brand-green-dark border-emerald-200'
                                                : 'bg-rose-50 text-rose-600 border-rose-200'
                                    }`}>
                                        {t.is_kredit ? <ArrowDownCircle size={18} aria-hidden="true" /> : <ArrowUpCircle size={18} aria-hidden="true" />}
                                    </div>

                                    <div className="flex-1 min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <p className={`text-sm sm:text-base font-bold text-slate-800 truncate ${dibatalkan ? 'line-through' : ''}`}>
                                                {t.keterangan}
                                            </p>
                                            {dibatalkan && (
                                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 shrink-0">
                                                    Dibatalkan ({t.dibatalkan_pada})
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs text-slate-500 mt-0.5">
                                            <span className="font-mono">{t.no_bukti}</span> &bull; {t.tanggal} &bull; Saldo: <Nominal nilai={t.saldo_sesudah} tampil={nominalTampil} />
                                        </p>
                                    </div>

                                    <div className="text-right shrink-0">
                                        <p className={`text-sm sm:text-base font-extrabold tabular-nums ${
                                            dibatalkan
                                                ? 'line-through text-slate-500'
                                                : t.is_kredit
                                                    ? 'text-brand-green-dark'
                                                    : 'text-rose-600'
                                        }`}>
                                            {t.is_kredit ? '+' : '−'}<Nominal nilai={t.nominal} tampil={nominalTampil} />
                                        </p>
                                        {t.bukti_url && (
                                            <a
                                                href={t.bukti_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="mt-0.5 inline-flex items-center gap-1 text-xs font-bold text-brand-navy hover:underline"
                                            >
                                                Bukti
                                                <ExternalLink size={11} aria-hidden="true" />
                                            </a>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </Card>
                )
            ) : (
                bunga.length === 0 ? (
                    <Card padding="lg" className="text-center py-10">
                        <p className="text-sm font-semibold text-slate-700">Belum ada bunga tabungan yang diposting.</p>
                        <p className="text-xs text-slate-500 mt-1">Bunga dihitung harian dan diposting setiap periode bulanan.</p>
                    </Card>
                ) : (
                    <Card padding="none" className="overflow-hidden">
                        <div className="px-4 sm:px-5 py-3.5 border-b border-slate-100 flex items-center gap-2 bg-slate-50/70">
                            <Percent size={15} className="text-brand-green-dark" aria-hidden="true" />
                            <h3 className="text-xs font-bold uppercase tracking-wider text-slate-700">
                                Bunga Tabungan Didapat
                            </h3>
                        </div>
                        <div className="divide-y divide-slate-100">
                            {bunga.map((b) => (
                                <div key={b.id} className="flex items-center justify-between gap-3 px-4 sm:px-5 py-3.5">
                                    <div>
                                        <p className="text-sm font-bold text-slate-800">{formatBulanPeriode(b.periode)}</p>
                                        <p className="text-xs text-slate-500 mt-0.5">
                                            Tarif {formatBunga(b.suku_bunga_snapshot)}/thn &bull; {b.jumlah_hari} hari &bull; Dasar <Nominal nilai={b.saldo_dasar} tampil={nominalTampil} />
                                        </p>
                                    </div>
                                    <p className="text-sm sm:text-base font-extrabold text-brand-green-dark tabular-nums shrink-0">
                                        +<Nominal nilai={b.bunga_bersih} tampil={nominalTampil} />
                                    </p>
                                </div>
                            ))}
                        </div>
                    </Card>
                )
            )}
        </div>
    );
}

function RiwayatShu({
    riwayatShu = [],
    rekeningTersimpan = [],
    tabungan = null,
    userHasPin = false,
    nominalTampil = false,
    defaultAtasNama = '',
}) {
    if (riwayatShu.length === 0) {
        return (
            <Card padding="lg" className="text-center py-10">
                <div className="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3">
                    <Sparkles size={22} aria-hidden="true" />
                </div>
                <p className="text-sm font-bold text-slate-800">Belum Ada Riwayat Pembagian SHU</p>
                <p className="text-xs sm:text-sm text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
                    Riwayat pembagian Sisa Hasil Usaha tahunan Anda akan tercatat di sini setelah periode buku disahkan.
                </p>
            </Card>
        );
    }

    const shuTerbaruBelumSelesai = riwayatShu.find((s) => s.status_bayar !== 'sudah') ?? null;
    const arsipShu = shuTerbaruBelumSelesai
        ? riwayatShu.filter((s) => s.detail_id !== shuTerbaruBelumSelesai.detail_id)
        : riwayatShu;

    return (
        <div className="space-y-4">
            {shuTerbaruBelumSelesai && (
                <ShuNotifikasiCard
                    shuAnggota={shuTerbaruBelumSelesai}
                    rekeningTersimpan={rekeningTersimpan}
                    tabungan={tabungan}
                    userHasPin={userHasPin}
                    nominalTampil={nominalTampil}
                    variant="full"
                    defaultAtasNama={defaultAtasNama}
                />
            )}

            {arsipShu.length > 0 && (
                <div className="space-y-3">
                    {arsipShu.map((item) => {
                        const ditabungkan = item.status_bayar === 'sudah' && item.metode_penyaluran === 'tabungan';
                        const badgeCls = item.status_bayar === 'sudah'
                            ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
                            : 'bg-sky-50 text-sky-700 border-sky-200';
                        const badgeText = ditabungkan
                            ? 'Masuk Tabungan'
                            : item.status_bayar === 'sudah'
                                ? 'Sudah Dicairkan'
                                : 'Menunggu Pencairan';

                        return (
                            <Card key={item.detail_id} padding="lg">
                                <div className="flex flex-wrap items-start justify-between gap-3 pb-3.5 border-b border-slate-100">
                                    <div>
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                                                Tahun Buku {item.tahun_buku}
                                            </p>
                                            {item.kode_batch && (
                                                <span className="font-mono text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md">
                                                    {item.kode_batch}
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xl font-extrabold text-[#0F1E36] tabular-nums mt-1">
                                            <Nominal nilai={item.shu_bersih} tampil={nominalTampil} />
                                        </p>
                                    </div>
                                    <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold border ${badgeCls}`}>
                                        {item.status_bayar === 'sudah' && <CheckCircle2 size={12} aria-hidden="true" />}
                                        {badgeText}
                                    </span>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-3.5 text-xs">
                                    <div>
                                        <p className="text-slate-500">Jasa Simpanan</p>
                                        <p className="font-bold text-slate-800 tabular-nums mt-0.5">
                                            <Nominal nilai={item.shu_modal} tampil={nominalTampil} />
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-slate-500">Jasa Pinjaman</p>
                                        <p className="font-bold text-slate-800 tabular-nums mt-0.5">
                                            <Nominal nilai={item.shu_transaksi} tampil={nominalTampil} />
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-slate-500">Tujuan / Tanggal Salur</p>
                                        <p className="font-semibold text-slate-800 mt-0.5">
                                            {ditabungkan
                                                ? `Tabungan (${item.tanggal_penyaluran || '-'})`
                                                : item.metode_penyaluran === 'tunai'
                                                    ? `Tunai (${item.tanggal_penyaluran || '-'})`
                                                    : `${item.rekening_bank ?? '-'} ${item.rekening_nomor ? maskRekening(item.rekening_nomor, nominalTampil) : ''} (${item.tanggal_penyaluran || '-'})`}
                                        </p>
                                    </div>
                                </div>
                            </Card>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
