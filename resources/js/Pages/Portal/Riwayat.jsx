import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, router, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ChevronDown, CheckCircle2, Clock, XCircle, ArrowLeft,
    HandCoins, PiggyBank, TrendingUp, Eye, EyeOff, Wallet, ArrowDownCircle, ArrowUpCircle, Percent, Sparkles, X,
} from 'lucide-react';
import Card from '@/Components/ui/Card';
import Nominal, { usePrivasiNominal } from '@/Components/ui/Nominal';
import ShuNotifikasiCard from '@/Pages/Portal/Partials/ShuNotifikasiCard';

const statusLabel = {
    diajukan: 'Diajukan',
    approved_admin: 'Diteruskan Sekretaris',
    approved_bendahara: 'Disetujui Bendahara',
    approved_ketua: 'Disetujui (Menunggu Cair)',
    aktif: 'Aktif',
    lunas: 'Lunas',
    ditolak: 'Ditolak',
    dibatalkan: 'Dibatalkan',
    dihapusbukukan: 'Dihapusbukukan',
};

const statusStyle = {
    aktif: 'bg-blue-50 text-blue-700',
    lunas: 'bg-brand-green-light text-brand-green-dark',
    ditolak: 'bg-red-50 text-red-600',
    dibatalkan: 'bg-slate-100 text-slate-600',
    diajukan: 'bg-amber-50 text-amber-700',
    approved_admin: 'bg-sky-50 text-sky-700',
    approved_bendahara: 'bg-amber-50 text-amber-700',
    approved_ketua: 'bg-emerald-50 text-emerald-700',
    dihapusbukukan: 'bg-rose-50 text-rose-700',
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

const jenisSimpananLabel = { pokok: 'Simpanan Pokok', wajib: 'Simpanan Wajib', dana_sosial: 'Dana Sosial' };

export default function Riwayat({
    pinjaman,
    simpanan,
    tabunganRekening = null,
    tabunganTransaksi = [],
    tabunganBunga = [],
    riwayatShu = [],
    rekeningTersimpan = [],
    userHasPin = false,
    tabAwal = null,
    daftarBulanTersedia,
    bulanFilter,
    ringkasan,
}) {
    const { auth, flash } = usePage().props;
    const [tab, setTab] = useState(() => (
        ['pinjaman', 'simpanan', 'tabungan', 'shu'].includes(tabAwal) ? tabAwal : 'pinjaman'
    ));
    const [statusDitutup, setStatusDitutup] = useState(false);
    const [nominalTampil, alihNominal] = usePrivasiNominal();

    const adaShuButuhAksi = riwayatShu.some(
        (s) => s.status_bayar !== 'sudah' && (s.pilihan_anggota === 'belum' || (s.pilihan_anggota === 'cairkan' && !s.rekening_nomor))
    );

    const eyeAction = (
        <button
            type="button"
            onClick={alihNominal}
            aria-label={nominalTampil ? 'Sembunyikan nominal' : 'Tampilkan nominal'}
            className="w-9 h-9 rounded-full flex items-center justify-center text-slate-500 hover:text-brand-navy active:scale-95 transition-all"
        >
            {nominalTampil ? <EyeOff size={18} /> : <Eye size={18} />}
        </button>
    );

    return (
        <AnggotaLayout mobileTitle="Riwayat Transaksi" backHref={route('portal.dashboard')} mobileAction={eyeAction}>
            <Head title="Riwayat" />

            <Link href={route('portal.dashboard')} className="hidden sm:inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-brand-navy mb-4">
                <ArrowLeft size={16} />
                Kembali ke Beranda
            </Link>

            <div className="mb-5 flex items-start justify-between gap-3">
                <div>
                    <h1 className="text-xl sm:text-2xl font-bold text-slate-800">Riwayat</h1>
                    <p className="text-sm sm:text-base text-slate-400 mt-1">Riwayat lengkap pinjaman dan simpanan Anda</p>
                </div>
                <button
                    type="button"
                    onClick={alihNominal}
                    aria-label={nominalTampil ? 'Sembunyikan nominal' : 'Tampilkan nominal'}
                    aria-pressed={nominalTampil}
                    className="hidden sm:flex shrink-0 w-10 h-10 rounded-full border border-slate-200 text-slate-500 hover:text-brand-navy hover:border-brand-navy/30 hover:bg-slate-50 items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
                >
                    {nominalTampil ? <EyeOff size={18} aria-hidden="true" /> : <Eye size={18} aria-hidden="true" />}
                </button>
            </div>

            {/* Ringkasan */}
            <div className="-mx-4 px-4 sm:mx-0 sm:px-0 flex sm:grid sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 mb-6 overflow-x-auto sm:overflow-visible snap-x snap-mandatory sm:snap-none pb-1 sm:pb-0 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                <div className="bg-white rounded-2xl border border-slate-100 p-4 sm:p-5 snap-start shrink-0 w-[78%] sm:w-auto sm:shrink">
                    <div className="w-10 h-10 rounded-xl bg-brand-navy/5 text-brand-navy flex items-center justify-center mb-3">
                        <HandCoins size={20} />
                    </div>
                    <p className="text-sm text-slate-400">Total Pinjaman Diajukan</p>
                    <p className="text-xl font-bold text-slate-800 mt-0.5 tabular-nums">{ringkasan.total_pinjaman_diajukan}x</p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-100 p-4 sm:p-5 snap-start shrink-0 w-[78%] sm:w-auto sm:shrink">
                    <div className="w-10 h-10 rounded-xl bg-brand-green-light text-brand-green-dark flex items-center justify-center mb-3">
                        <CheckCircle2 size={20} />
                    </div>
                    <p className="text-sm text-slate-400">Pinjaman Lunas</p>
                    <p className="text-xl font-bold text-slate-800 mt-0.5 tabular-nums">{ringkasan.total_pinjaman_lunas}x</p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-100 p-4 sm:p-5 snap-start shrink-0 w-[78%] sm:w-auto sm:shrink">
                    <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center mb-3">
                        <PiggyBank size={20} />
                    </div>
                    <p className="text-sm text-slate-400">Total Simpanan Terkumpul</p>
                    <p className="text-lg font-bold text-slate-800 mt-0.5 tabular-nums break-words"><Nominal nilai={ringkasan.total_simpanan_terkumpul} tampil={nominalTampil} /></p>
                </div>
                <div className="bg-white rounded-2xl border border-slate-100 p-4 sm:p-5 snap-start shrink-0 w-[78%] sm:w-auto sm:shrink">
                    <div className="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center mb-3">
                        <Wallet size={20} />
                    </div>
                    <p className="text-sm text-slate-400">Saldo Tabungan Anggota</p>
                    <p className="text-lg font-bold text-slate-800 mt-0.5 tabular-nums break-words"><Nominal nilai={ringkasan.saldo_tabungan ?? 0} tampil={nominalTampil} /></p>
                </div>
            </div>

            {/* Tab */}
            {flash?.status && !statusDitutup && (
                <div
                    role="status"
                    className="mb-4 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 flex items-center justify-between gap-3 text-sm font-semibold text-emerald-900"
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

            <div className="flex items-stretch gap-1 mb-5 bg-slate-100 p-1 rounded-xl w-full sm:w-fit overflow-x-auto">
                <button
                    onClick={() => setTab('pinjaman')}
                    className={`flex-1 sm:flex-none px-4 min-h-[44px] text-sm font-semibold rounded-lg transition-colors whitespace-nowrap ${
                        tab === 'pinjaman' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500'
                    }`}
                >
                    Pinjaman
                </button>
                <button
                    onClick={() => setTab('simpanan')}
                    className={`flex-1 sm:flex-none px-4 min-h-[44px] text-sm font-semibold rounded-lg transition-colors whitespace-nowrap ${
                        tab === 'simpanan' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500'
                    }`}
                >
                    Simpanan
                </button>
                <button
                    onClick={() => setTab('tabungan')}
                    className={`flex-1 sm:flex-none px-4 min-h-[44px] text-sm font-semibold rounded-lg transition-colors whitespace-nowrap ${
                        tab === 'tabungan' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500'
                    }`}
                >
                    Tabungan
                </button>
                <button
                    onClick={() => setTab('shu')}
                    className={`flex-1 sm:flex-none inline-flex items-center justify-center gap-1.5 px-4 min-h-[44px] text-sm font-semibold rounded-lg transition-colors whitespace-nowrap ${
                        tab === 'shu' ? 'bg-white text-slate-800 shadow-sm' : 'text-slate-500'
                    }`}
                >
                    <span>SHU</span>
                    {adaShuButuhAksi && (
                        <span className="w-2 h-2 rounded-full bg-amber-500" aria-label="Perlu pilihan" />
                    )}
                </button>
            </div>

            {tab === 'pinjaman' && <RiwayatPinjaman pinjaman={pinjaman} nominalTampil={nominalTampil} />}
            {tab === 'simpanan' && (
                <RiwayatSimpanan
                    simpanan={simpanan}
                    daftarBulanTersedia={daftarBulanTersedia}
                    bulanFilter={bulanFilter}
                    nominalTampil={nominalTampil}
                />
            )}
            {tab === 'tabungan' && (
                <RiwayatTabungan
                    rekening={tabunganRekening}
                    transaksi={tabunganTransaksi}
                    bunga={tabunganBunga}
                    totalBunga={ringkasan.total_bunga_tabungan ?? 0}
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
        </AnggotaLayout>
    );
}

function RiwayatPinjaman({ pinjaman, nominalTampil }) {
    const [expandedId, setExpandedId] = useState(null);

    if (pinjaman.length === 0) {
        return (
            <div className="bg-white rounded-2xl border border-slate-100 p-10 text-center">
                <p className="text-base text-slate-400">Belum ada riwayat pinjaman.</p>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            {pinjaman.map((p) => {
                const isExpanded = expandedId === p.id;
                const StatusIcon = statusIcon[p.status] ?? Clock;
                const progress = p.angsuran.length > 0
                    ? Math.round((p.angsuran.filter((a) => a.status === 'lunas').length / p.angsuran.length) * 100)
                    : 0;

                return (
                    <div key={p.id} className="bg-white rounded-2xl border border-slate-100 overflow-hidden">
                        <button
                            onClick={() => setExpandedId(isExpanded ? null : p.id)}
                            className="w-full flex items-center gap-3 sm:gap-4 p-4 sm:p-5 min-h-[72px] text-left hover:bg-slate-50 active:bg-slate-100 transition-colors"
                        >
                            <div className={`w-11 h-11 rounded-xl flex items-center justify-center shrink-0 ${statusStyle[p.status]}`}>
                                <StatusIcon size={20} />
                            </div>

                            <div className="flex-1 min-w-0">
                                <div className="flex items-center gap-2 flex-wrap">
                                    <p className="text-base sm:text-lg font-bold text-slate-800 tabular-nums break-words"><Nominal nilai={p.nominal} tampil={nominalTampil} /></p>
                                    <span className={`px-2.5 py-0.5 rounded-full text-xs font-semibold ${statusStyle[p.status]}`}>
                                        {statusLabel[p.status]}
                                    </span>
                                </div>
                                <p className="text-sm text-slate-400 mt-0.5">
                                    {p.tenor_bulan} bulan &bull; Diajukan {p.tanggal_pengajuan}
                                </p>
                                {(p.nominal_diminta !== p.nominal || p.nominal_disetujui_bendahara || p.nominal_disetujui) && (
                                    <p className="text-xs text-slate-400 mt-1">
                                        Diminta <Nominal nilai={p.nominal_diminta} tampil={nominalTampil} />
                                        {p.nominal_disetujui_bendahara ? <> → Bendahara <Nominal nilai={p.nominal_disetujui_bendahara} tampil={nominalTampil} /></> : ''}
                                        {p.nominal_disetujui ? <> → Final <Nominal nilai={p.nominal_disetujui} tampil={nominalTampil} /></> : ''}
                                    </p>
                                )}
                                {p.status === 'aktif' && (
                                    <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden mt-2 max-w-xs">
                                        <div className="h-full bg-brand-green rounded-full" style={{ width: `${progress}%` }} />
                                    </div>
                                )}
                            </div>

                            <ChevronDown
                                size={18}
                                className={`text-slate-400 transition-transform shrink-0 ${isExpanded ? 'rotate-180' : ''}`}
                            />
                        </button>

                        {isExpanded && (
                            <div className="border-t border-slate-100">
                                {p.keperluan && (
                                    <div className="p-4 bg-slate-50 border-b border-slate-100">
                                        <p className="text-xs text-slate-400 mb-0.5">Keperluan</p>
                                        <p className="text-sm text-slate-700">{p.keperluan}</p>
                                    </div>
                                )}
                                {p.rekening?.bank && (
                                    <div className="p-4 border-b border-slate-100">
                                        <p className="text-xs text-slate-400 mb-0.5">Rekening Tujuan</p>
                                        <p className="text-sm font-semibold text-slate-700">{p.rekening.bank} &bull; {p.rekening.no_rekening}</p>
                                        <p className="text-xs text-slate-400">a.n. {p.rekening.atas_nama}</p>
                                    </div>
                                )}

                                {p.status === 'approved_ketua' && (
                                    <div className="p-4 bg-emerald-50 border-b border-emerald-100">
                                        <p className="text-sm font-semibold text-emerald-800 mb-0.5">Pinjaman Disetujui — Menunggu Pencairan Akhir Bulan</p>
                                        <p className="text-xs sm:text-sm text-emerald-700">
                                            Pengajuan pinjaman Anda telah disetujui Ketua dan dijadwalkan cair pada akhir bulan oleh Bendahara. Notifikasi WhatsApp beserta bukti transfer akan dikirimkan setelah dana ditransfer.
                                        </p>
                                    </div>
                                )}

                                {(p.tanggal_pencairan || p.bukti_pencairan_url) && (
                                    <div className="p-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 bg-slate-50/50">
                                        <div>
                                            <p className="text-xs text-slate-400">Tanggal Pencairan</p>
                                            <p className="text-sm font-semibold text-slate-700">{p.tanggal_pencairan || '-'}</p>
                                        </div>
                                        {p.bukti_pencairan_url && (
                                            <a
                                                href={p.bukti_pencairan_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-brand-navy text-white text-xs font-semibold hover:opacity-95"
                                            >
                                                Lihat Bukti Transfer
                                            </a>
                                        )}
                                    </div>
                                )}

                                {p.status === 'ditolak' && (p.catatan_bendahara || p.catatan_ketua || p.catatan_admin) && (
                                    <div className="p-4 bg-red-50 border-b border-slate-100">
                                        <p className="text-sm font-semibold text-red-700 mb-0.5">Alasan Penolakan</p>
                                        <p className="text-sm text-red-600">{p.catatan_ketua || p.catatan_bendahara || p.catatan_admin}</p>
                                    </div>
                                )}

                                {p.status === 'dibatalkan' && (
                                    <div className="p-4 bg-slate-50 border-b border-slate-100">
                                        <p className="text-sm font-semibold text-slate-700 mb-0.5">
                                            Pengajuan Dibatalkan {p.dibatalkan_pada ? `(${p.dibatalkan_pada})` : ''}
                                        </p>
                                        <p className="text-sm text-slate-600">{p.alasan_batal || 'Dibatalkan sebelum pencairan.'}</p>
                                    </div>
                                )}

                                {p.angsuran.length === 0 ? (
                                    <p className="p-5 text-sm text-slate-400">
                                        Jadwal angsuran belum tersedia (pinjaman belum aktif).
                                    </p>
                                ) : (
                                    <div className="divide-y divide-slate-50">
                                        {p.riwayatPerubahan?.length > 0 && (
                                            <div className="p-4 bg-amber-50 border-b border-slate-100">
                                                <p className="text-sm font-bold text-amber-800 mb-2">Riwayat Perubahan Tenor</p>
                                                {p.riwayatPerubahan.map((r, i) => (
                                                    <div key={i} className="text-sm text-amber-700 mb-2">
                                                        <p>{r.tanggal} — {r.tipe} (tenor {r.tenor_lama} → {r.tenor_baru ?? '-'} bulan, berlaku {r.bulan_berlaku})</p>
                                                        {r.jadwalLama.length > 0 && (
                                                            <details className="mt-1">
                                                                <summary className="cursor-pointer text-xs underline">Lihat jadwal lama yang digantikan</summary>
                                                                <div className="mt-1.5 pl-3 space-y-1">
                                                                    {r.jadwalLama.map((jl) => (
                                                                        <p key={jl.cicilan_ke} className="text-xs text-amber-600">
                                                                            Cicilan ke-{jl.cicilan_ke}: <Nominal nilai={jl.total_bayar} tampil={nominalTampil} /> ({jl.status})
                                                                        </p>
                                                                    ))}
                                                                </div>
                                                            </details>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                        {p.angsuran.map((a) => (
                                            <div key={a.cicilan_ke} className="flex items-center justify-between px-5 py-3">
                                                <div className="flex items-center gap-3">
                                                    {a.status === 'lunas' ? (
                                                        <CheckCircle2 size={18} className="text-brand-green shrink-0" />
                                                    ) : (
                                                        <Clock size={18} className="text-slate-300 shrink-0" />
                                                    )}
                                                    <div>
                                                        <p className="text-sm font-semibold text-slate-700">
                                                            Cicilan ke-{a.cicilan_ke}
                                                        </p>
                                                        <p className="text-xs text-slate-400">
                                                            Jatuh tempo {a.tanggal_jatuh_tempo}
                                                            {a.tanggal_konfirmasi_bayar && ` \u00b7 Dibayar ${a.tanggal_konfirmasi_bayar}`}
                                                        </p>
                                                    </div>
                                                </div>
                                                <p className="text-sm font-bold text-slate-800">
                                                    <Nominal nilai={a.total_bayar} tampil={nominalTampil} />
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

function RiwayatSimpanan({ simpanan, daftarBulanTersedia, bulanFilter, nominalTampil }) {
    function ubahFilterBulan(bulan) {
        router.get(route('portal.riwayat'), bulan ? { bulan } : {}, { preserveState: true, preserveScroll: true });
    }

    return (
        <div>
            {daftarBulanTersedia.length > 0 && (
                <div className="mb-4">
                    <select
                        value={bulanFilter ?? ''}
                        onChange={(e) => ubahFilterBulan(e.target.value)}
                        className="w-full sm:w-auto px-4 min-h-[48px] text-base font-semibold rounded-xl border border-slate-300 bg-white focus:border-brand-green outline-none"
                    >
                        <option value="">Semua Periode</option>
                        {daftarBulanTersedia.map((b) => (
                            <option key={b} value={b}>{b}</option>
                        ))}
                    </select>
                </div>
            )}

            {simpanan.length === 0 ? (
                <div className="bg-white rounded-2xl border border-slate-100 p-10 text-center">
                    <p className="text-base text-slate-400">Belum ada riwayat simpanan.</p>
                </div>
            ) : (
                <div className="bg-white rounded-2xl border border-slate-100 divide-y divide-slate-50">
                    {simpanan.map((s, i) => (
                        <div key={i} className="flex items-center gap-4 px-5 py-4">
                            <div className="w-10 h-10 rounded-xl bg-brand-green-light text-brand-green-dark flex items-center justify-center shrink-0">
                                <TrendingUp size={18} />
                            </div>
                            <div className="flex-1">
                                <p className="text-base font-semibold text-slate-700">
                                    {jenisSimpananLabel[s.jenis]}
                                </p>
                                <p className="text-sm text-slate-400">
                                    Periode {s.bulan_periode} &bull; {s.tanggal_input}
                                </p>
                            </div>
                            <p className="text-base font-bold text-slate-800">
                                <Nominal nilai={s.jumlah} tampil={nominalTampil} />
                            </p>
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

function RiwayatTabungan({ rekening, transaksi = [], bunga = [], totalBunga = 0, nominalTampil }) {
    if (!rekening) {
        return (
            <div className="bg-white rounded-2xl border border-slate-100 p-8 text-center">
                <p className="text-base text-slate-500 mb-3">Anda belum memiliki rekening tabungan anggota.</p>
                <Link
                    href={route('portal.tabungan.index')}
                    className="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-brand-navy text-white text-sm font-semibold hover:opacity-95"
                >
                    Buka Menu Tabungan
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-4">
            <div className="bg-white rounded-2xl border border-slate-100 p-4 sm:p-5 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-xs font-semibold text-slate-500">
                        Rekening {rekening.no_rekening || '(Menunggu Verifikasi)'}
                    </p>
                    <p className="text-sm text-slate-500 mt-1">
                        Total bunga diterima: <strong className="text-brand-green-dark"><Nominal nilai={totalBunga} tampil={nominalTampil} /></strong>
                    </p>
                </div>
                <Link
                    href={route('portal.tabungan.index')}
                    className="px-4 py-2 rounded-xl bg-brand-green-light text-brand-green-dark text-sm font-semibold hover:bg-emerald-100 transition-colors"
                >
                    Kelola / Setor / Tarik
                </Link>
            </div>

            {bunga.length > 0 && (
                <div className="bg-white rounded-2xl border border-slate-100 overflow-hidden">
                    <div className="px-5 py-3.5 border-b border-slate-100 flex items-center gap-2">
                        <Percent size={16} className="text-brand-green-dark" />
                        <h3 className="text-sm font-bold text-slate-800">Bunga Tabungan Didapat</h3>
                    </div>
                    <div className="divide-y divide-slate-50">
                        {bunga.map((b) => (
                            <div key={b.id} className="flex items-center justify-between px-5 py-3">
                                <div>
                                    <p className="text-sm font-semibold text-slate-700">Periode {b.periode}</p>
                                    <p className="text-xs text-slate-400">
                                        Tarif {b.suku_bunga_snapshot}% / thn &bull; {b.jumlah_hari} hari &bull; Dasar <Nominal nilai={b.saldo_dasar} tampil={nominalTampil} />
                                    </p>
                                </div>
                                <p className="text-sm font-bold text-brand-green-dark tabular-nums">
                                    +<Nominal nilai={b.bunga_bersih} tampil={nominalTampil} />
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {transaksi.length === 0 ? (
                <div className="bg-white rounded-2xl border border-slate-100 p-10 text-center">
                    <p className="text-base text-slate-400">Belum ada mutasi tabungan.</p>
                </div>
            ) : (
                <div className="bg-white rounded-2xl border border-slate-100 divide-y divide-slate-50">
                    {transaksi.map((t) => (
                        <div key={t.id} className="flex items-center gap-4 px-5 py-4">
                            <div className={`w-10 h-10 rounded-xl flex items-center justify-center shrink-0 ${t.is_kredit ? 'bg-brand-green-light text-brand-green-dark' : 'bg-rose-50 text-rose-600'}`}>
                                {t.is_kredit ? <ArrowDownCircle size={18} /> : <ArrowUpCircle size={18} />}
                            </div>
                            <div className="flex-1 min-w-0">
                                <p className="text-sm sm:text-base font-semibold text-slate-700 truncate">{t.keterangan}</p>
                                <p className="text-xs sm:text-sm text-slate-400">
                                    {t.no_bukti} &bull; {t.tanggal} &bull; Saldo: <Nominal nilai={t.saldo_sesudah} tampil={nominalTampil} />
                                </p>
                            </div>
                            <div className="text-right shrink-0">
                                <p className={`text-sm sm:text-base font-bold tabular-nums ${t.is_kredit ? 'text-brand-green-dark' : 'text-rose-600'}`}>
                                    {t.is_kredit ? '+' : '−'}<Nominal nilai={t.nominal} tampil={nominalTampil} />
                                </p>
                                {t.bukti_url && (
                                    <a href={t.bukti_url} target="_blank" rel="noreferrer" className="text-xs font-semibold text-brand-navy hover:underline">
                                        Lihat bukti
                                    </a>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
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
                <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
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
                                        <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                                            Tahun Buku {item.tahun_buku}
                                        </p>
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
                                                    : `${item.rekening_bank ?? '-'} ${item.rekening_nomor ?? ''} (${item.tanggal_penyaluran || '-'})`}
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
